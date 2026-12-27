<?php
/**
 * Donation Tracking & Distribution Confirmation API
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

$user = require_role('donor', 'ngo', 'recipient');
$pdo = get_db_connection();
$action = $_POST['action'] ?? '';
$txId   = (int)($_POST['transaction_id'] ?? 0);
$notes  = sanitize_multiline($_POST['summary_notes'] ?? '');

if ($txId <= 0 || !in_array($action, ['confirm_handover', 'confirm_collection'], true)) {
    json_response(['success' => false, 'message' => 'Invalid tracking action or transaction ID.'], 400);
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare('
        SELECT dt.*, fd.food_name, fd.unit, fd.reference_number AS donation_ref
        FROM DonationTransactions dt
        INNER JOIN FoodDonations fd ON fd.donation_id = dt.donation_id
        WHERE dt.transaction_id = ?
        FOR UPDATE
    ');
    $stmt->execute([$txId]);
    $tx = $stmt->fetch();

    if (!$tx) {
        $pdo->rollBack();
        json_response(['success' => false, 'message' => 'Transaction record not found.'], 404);
    }

    if ($tx['transaction_status'] !== 'In Progress') {
        $pdo->rollBack();
        json_response(['success' => false, 'message' => 'This distribution transaction is already ' . $tx['transaction_status'] . '.'], 422);
    }

    $uid = (int)$user['user_id'];

    if ($action === 'confirm_handover') {
        if ((int)$tx['donor_id'] !== $uid) {
            $pdo->rollBack();
            json_response(['success' => false, 'message' => 'Only the donor of this listing can confirm handover.'], 403);
        }
        if ((int)$tx['donor_handover_confirmed'] === 1) {
            $pdo->rollBack();
            json_response(['success' => false, 'message' => 'Donor handover has already been confirmed.'], 422);
        }

        $bothConfirmed = ((int)$tx['recipient_collection_confirmed'] === 1);
        $newStatus = $bothConfirmed ? 'Completed' : 'In Progress';
        $completedAt = $bothConfirmed ? date('Y-m-d H:i:s') : null;

        $combinedNotes = trim(($tx['summary_notes'] ? $tx['summary_notes'] . "\n" : '') . ($notes !== '' ? 'Donor: ' . $notes : ''));

        $pdo->prepare('
            UPDATE DonationTransactions
            SET donor_handover_confirmed = 1,
                donor_confirmed_at = NOW(),
                transaction_status = ?,
                completed_at = COALESCE(completed_at, ?),
                summary_notes = ?
            WHERE transaction_id = ?
        ')->execute([$newStatus, $completedAt, $combinedNotes ?: null, $txId]);

        if ($bothConfirmed) {
            $pdo->prepare("UPDATE CollectionRequests SET status = 'Completed' WHERE request_id = ?")
                ->execute([(int)$tx['request_id']]);
            recalculate_donation_status($pdo, (int)$tx['donation_id']);
            create_notification(
                $pdo,
                (int)$tx['recipient_id'],
                'Distribution Completed!',
                "Transaction {$tx['transaction_code']} for {$tx['food_name']} is now fully completed.",
                'tracking.php'
            );
            $msg = 'Handover confirmed! Distribution transaction is now Completed.';
        } else {
            create_notification(
                $pdo,
                (int)$tx['recipient_id'],
                'Food Handed Over by Donor',
                "Donor confirmed handover for {$tx['food_name']} ({$tx['transaction_code']}). Please confirm collection once received.",
                'tracking.php'
            );
            $msg = 'Handover confirmed! Waiting for recipient collection confirmation.';
        }

        $pdo->commit();
        json_response(['success' => true, 'message' => $msg]);
    }

    // confirm_collection
    if ((int)$tx['recipient_id'] !== $uid) {
        $pdo->rollBack();
        json_response(['success' => false, 'message' => 'Only the assigned recipient/NGO can confirm collection.'], 403);
    }
    if ((int)$tx['recipient_collection_confirmed'] === 1) {
        $pdo->rollBack();
        json_response(['success' => false, 'message' => 'Collection has already been confirmed.'], 422);
    }

    $bothConfirmed = ((int)$tx['donor_handover_confirmed'] === 1);
    $newStatus = $bothConfirmed ? 'Completed' : 'In Progress';
    $completedAt = $bothConfirmed ? date('Y-m-d H:i:s') : null;

    $combinedNotes = trim(($tx['summary_notes'] ? $tx['summary_notes'] . "\n" : '') . ($notes !== '' ? 'Recipient: ' . $notes : ''));

    $pdo->prepare('
        UPDATE DonationTransactions
        SET recipient_collection_confirmed = 1,
            recipient_confirmed_at = NOW(),
            transaction_status = ?,
            completed_at = COALESCE(completed_at, ?),
            summary_notes = ?
        WHERE transaction_id = ?
    ')->execute([$newStatus, $completedAt, $combinedNotes ?: null, $txId]);

    if ($bothConfirmed) {
        $pdo->prepare("UPDATE CollectionRequests SET status = 'Completed' WHERE request_id = ?")
            ->execute([(int)$tx['request_id']]);
        recalculate_donation_status($pdo, (int)$tx['donation_id']);
        create_notification(
            $pdo,
            (int)$tx['donor_id'],
            'Food Collection Completed!',
            "Recipient confirmed receipt of {$tx['food_name']} ({$tx['transaction_code']}). Distribution is complete.",
            'tracking.php'
        );
        $msg = 'Collection confirmed! Distribution transaction is now Completed.';
    } else {
        create_notification(
            $pdo,
            (int)$tx['donor_id'],
            'Recipient Confirmed Collection',
            "Recipient confirmed collection for {$tx['food_name']} ({$tx['transaction_code']}). Please confirm handover to complete.",
            'tracking.php'
        );
        $msg = 'Collection confirmed! Waiting for donor handover confirmation.';
    }

    $pdo->commit();
    json_response(['success' => true, 'message' => $msg]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Tracking confirmation error: ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'Unable to update distribution tracking.'], 500);
}
