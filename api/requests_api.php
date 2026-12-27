<?php
/**
 * Collection Requests API: Submit, Approve, Reject, Cancel (with DB Transactions)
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

$pdo = get_db_connection();
sync_expired_donations($pdo);
$action = $_POST['action'] ?? '';

if ($action === 'submit') {
    $user = require_role('ngo', 'recipient');
    if ($user['user_type'] === 'ngo' && !is_ngo_verified($user)) {
        json_response(['success' => false, 'message' => 'Your NGO account must be verified by an administrator before submitting requests.'], 403);
    }

    $donationId   = (int)($_POST['donation_id'] ?? 0);
    $reqQty       = isset($_POST['requested_quantity']) ? (float)$_POST['requested_quantity'] : 0;
    $orgOrName    = sanitize_text($_POST['organisation_or_recipient_name'] ?? '');
    $contact      = sanitize_text($_POST['contact_number'] ?? '');
    $pickupDt     = parse_datetime_input($_POST['preferred_pickup_datetime'] ?? '');
    $instructions = sanitize_multiline($_POST['additional_instructions'] ?? '');

    if ($donationId <= 0 || $reqQty <= 0) {
        json_response(['success' => false, 'message' => 'Please enter a valid requested quantity greater than zero.'], 422);
    }
    if (mb_strlen($orgOrName) < 2 || !validate_mobile_number($contact)) {
        json_response(['success' => false, 'message' => 'Valid recipient/organisation name and mobile number are required.'], 422);
    }
    if (!$pickupDt) {
        json_response(['success' => false, 'message' => 'Please provide a valid preferred pickup date and time.'], 422);
    }

    try {
        $pdo->beginTransaction();

        $donStmt = $pdo->prepare('SELECT * FROM FoodDonations WHERE donation_id = ? FOR UPDATE');
        $donStmt->execute([$donationId]);
        $don = $donStmt->fetch();

        if (!$don || $don['status'] === 'Removed') {
            $pdo->rollBack();
            json_response(['success' => false, 'message' => 'This food donation listing is no longer available.'], 404);
        }

        $now = new DateTimeImmutable('now');
        $exp = new DateTimeImmutable($don['expiry_datetime']);
        if ($exp <= $now || $don['status'] === 'Expired') {
            $pdo->rollBack();
            json_response(['success' => false, 'message' => 'This food donation has expired and cannot be requested.'], 422);
        }

        if ($don['status'] === 'Completed' || (float)$don['remaining_quantity'] <= 0) {
            $pdo->rollBack();
            json_response(['success' => false, 'message' => 'This donation has already been fully claimed.'], 422);
        }

        if ($reqQty > (float)$don['remaining_quantity']) {
            $pdo->rollBack();
            json_response([
                'success' => false,
                'message' => sprintf('Requested quantity exceeds available balance (%s).', format_qty($don['remaining_quantity'], $don['unit'])),
            ], 422);
        }

        if ($pickupDt <= $now) {
            $pdo->rollBack();
            json_response(['success' => false, 'message' => 'Preferred pickup time must be in the future.'], 422);
        }
        if ($pickupDt > $exp) {
            $pdo->rollBack();
            json_response(['success' => false, 'message' => 'Preferred pickup time must be before the food expiry time.'], 422);
        }

        // Prevent duplicate pending request from same recipient for same listing
        $dup = $pdo->prepare("SELECT request_id FROM CollectionRequests WHERE donation_id = ? AND recipient_id = ? AND status = 'Pending' LIMIT 1");
        $dup->execute([$donationId, (int)$user['user_id']]);
        if ($dup->fetch()) {
            $pdo->rollBack();
            json_response(['success' => false, 'message' => 'You already have a pending request for this donation.'], 409);
        }

        $ref = generate_reference('RP-REQ');
        $ins = $pdo->prepare('
            INSERT INTO CollectionRequests (
                reference_number, donation_id, recipient_id, requested_quantity,
                organisation_or_recipient_name, contact_number, preferred_pickup_datetime,
                additional_instructions, status
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ');
        $ins->execute([
            $ref,
            $donationId,
            (int)$user['user_id'],
            $reqQty,
            $orgOrName,
            $contact,
            $pickupDt->format('Y-m-d H:i:s'),
            $instructions ?: null,
            'Pending',
        ]);

        recalculate_donation_status($pdo, $donationId);

        create_notification(
            $pdo,
            (int)$don['donor_id'],
            'New Collection Request',
            "{$orgOrName} requested " . format_qty($reqQty, $don['unit']) . " of {$don['food_name']} ({$ref}).",
            'requests.php'
        );

        $pdo->commit();
        json_response([
            'success'   => true,
            'message'   => "Collection request submitted successfully! Reference: {$ref}",
            'reference' => $ref,
            'redirect'  => url('requests.php'),
        ], 201);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Submit request error: ' . $e->getMessage());
        json_response(['success' => false, 'message' => 'Unable to submit collection request.'], 500);
    }
}

if ($action === 'approve') {
    $user = require_role('donor');
    $requestId = (int)($_POST['request_id'] ?? 0);
    $remarks   = sanitize_text($_POST['donor_remarks'] ?? '');

    try {
        $pdo->beginTransaction();

        $reqStmt = $pdo->prepare('SELECT * FROM CollectionRequests WHERE request_id = ? FOR UPDATE');
        $reqStmt->execute([$requestId]);
        $req = $reqStmt->fetch();

        if (!$req) {
            $pdo->rollBack();
            json_response(['success' => false, 'message' => 'Collection request not found.'], 404);
        }
        if ($req['status'] !== 'Pending') {
            $pdo->rollBack();
            json_response(['success' => false, 'message' => 'Only pending requests can be approved.'], 422);
        }

        $donStmt = $pdo->prepare('SELECT * FROM FoodDonations WHERE donation_id = ? FOR UPDATE');
        $donStmt->execute([(int)$req['donation_id']]);
        $don = $donStmt->fetch();

        if (!$don || (int)$don['donor_id'] !== (int)$user['user_id']) {
            $pdo->rollBack();
            json_response(['success' => false, 'message' => 'You are not authorised to review this request.'], 403);
        }

        if ($don['status'] === 'Expired' || strtotime($don['expiry_datetime']) <= time()) {
            $pdo->rollBack();
            json_response(['success' => false, 'message' => 'Cannot approve request because the food listing has expired.'], 422);
        }

        $remQty = (float)$don['remaining_quantity'];
        $reqQty = (float)$req['requested_quantity'];
        if ($reqQty > $remQty) {
            $pdo->rollBack();
            json_response([
                'success' => false,
                'message' => sprintf('Insufficient remaining quantity (%s left) to approve this request.', format_qty($remQty, $don['unit'])),
            ], 422);
        }

        $newRemaining = round($remQty - $reqQty, 2);

        $pdo->prepare('UPDATE FoodDonations SET remaining_quantity = ? WHERE donation_id = ?')
            ->execute([$newRemaining, (int)$don['donation_id']]);

        $pdo->prepare("UPDATE CollectionRequests SET status = 'Approved', donor_remarks = ?, reviewed_at = NOW() WHERE request_id = ?")
            ->execute([$remarks ?: 'Approved by donor for scheduled pickup.', $requestId]);

        $txCode = generate_reference('RP-TX');
        $pdo->prepare('
            INSERT INTO DonationTransactions (
                transaction_code, request_id, donation_id, donor_id, recipient_id,
                collected_quantity, transaction_status
            ) VALUES (?, ?, ?, ?, ?, ?, ?)
        ')->execute([
            $txCode,
            $requestId,
            (int)$don['donation_id'],
            (int)$don['donor_id'],
            (int)$req['recipient_id'],
            $reqQty,
            'In Progress',
        ]);

        // Auto-reject competing pending requests if remaining_quantity reached 0 or cannot satisfy them
        $otherReqs = $pdo->prepare("SELECT request_id, recipient_id, requested_quantity FROM CollectionRequests WHERE donation_id = ? AND status = 'Pending' AND request_id <> ?");
        $otherReqs->execute([(int)$don['donation_id'], $requestId]);
        foreach ($otherReqs->fetchAll() as $other) {
            if ($newRemaining <= 0 || (float)$other['requested_quantity'] > $newRemaining) {
                $reason = $newRemaining <= 0
                    ? 'All available quantity has been allocated to an earlier approved request.'
                    : 'Remaining quantity is now less than your requested amount.';
                $pdo->prepare("UPDATE CollectionRequests SET status = 'Rejected', donor_remarks = ?, reviewed_at = NOW() WHERE request_id = ?")
                    ->execute([$reason, (int)$other['request_id']]);
                create_notification(
                    $pdo,
                    (int)$other['recipient_id'],
                    'Request Closed',
                    "Your request for {$don['food_name']} could not be fulfilled: {$reason}",
                    'requests.php'
                );
            }
        }

        recalculate_donation_status($pdo, (int)$don['donation_id']);

        create_notification(
            $pdo,
            (int)$req['recipient_id'],
            'Collection Request Approved!',
            "Your request ({$req['reference_number']}) for {$don['food_name']} has been approved. Tracking code: {$txCode}.",
            'tracking.php'
        );

        $pdo->commit();
        json_response([
            'success' => true,
            'message' => "Request {$req['reference_number']} approved! Tracking code {$txCode} created.",
        ]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Approve request error: ' . $e->getMessage());
        json_response(['success' => false, 'message' => 'Failed to approve request.'], 500);
    }
}

if ($action === 'reject') {
    $user = require_role('donor');
    $requestId = (int)($_POST['request_id'] ?? 0);
    $remarks   = sanitize_text($_POST['donor_remarks'] ?? '');

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare('
            SELECT cr.*, fd.donor_id, fd.food_name
            FROM CollectionRequests cr
            INNER JOIN FoodDonations fd ON fd.donation_id = cr.donation_id
            WHERE cr.request_id = ?
            FOR UPDATE
        ');
        $stmt->execute([$requestId]);
        $req = $stmt->fetch();

        if (!$req || (int)$req['donor_id'] !== (int)$user['user_id']) {
            $pdo->rollBack();
            json_response(['success' => false, 'message' => 'Request not found or access denied.'], 404);
        }
        if ($req['status'] !== 'Pending') {
            $pdo->rollBack();
            json_response(['success' => false, 'message' => 'Only pending requests can be rejected.'], 422);
        }

        $pdo->prepare("UPDATE CollectionRequests SET status = 'Rejected', donor_remarks = ?, reviewed_at = NOW() WHERE request_id = ?")
            ->execute([$remarks ?: 'Declined by donor.', $requestId]);

        recalculate_donation_status($pdo, (int)$req['donation_id']);

        create_notification(
            $pdo,
            (int)$req['recipient_id'],
            'Collection Request Declined',
            "Your request ({$req['reference_number']}) for {$req['food_name']} was declined.",
            'requests.php'
        );

        $pdo->commit();
        json_response(['success' => true, 'message' => 'Collection request rejected.']);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        json_response(['success' => false, 'message' => 'Failed to reject request.'], 500);
    }
}

if ($action === 'cancel') {
    $user = require_role('ngo', 'recipient');
    $requestId = (int)($_POST['request_id'] ?? 0);

    try {
        $pdo->beginTransaction();

        $reqStmt = $pdo->prepare('SELECT * FROM CollectionRequests WHERE request_id = ? AND recipient_id = ? FOR UPDATE');
        $reqStmt->execute([$requestId, (int)$user['user_id']]);
        $req = $reqStmt->fetch();

        if (!$req) {
            $pdo->rollBack();
            json_response(['success' => false, 'message' => 'Collection request not found.'], 404);
        }

        if (!in_array($req['status'], ['Pending', 'Approved'], true)) {
            $pdo->rollBack();
            json_response(['success' => false, 'message' => 'This request can no longer be cancelled.'], 422);
        }

        $donStmt = $pdo->prepare('SELECT * FROM FoodDonations WHERE donation_id = ? FOR UPDATE');
        $donStmt->execute([(int)$req['donation_id']]);
        $don = $donStmt->fetch();

        if ($req['status'] === 'Approved') {
            $txStmt = $pdo->prepare('SELECT * FROM DonationTransactions WHERE request_id = ? FOR UPDATE');
            $txStmt->execute([$requestId]);
            $tx = $txStmt->fetch();

            if ($tx && ((int)$tx['donor_handover_confirmed'] === 1 || (int)$tx['recipient_collection_confirmed'] === 1)) {
                $pdo->rollBack();
                json_response(['success' => false, 'message' => 'Cannot cancel after handover or collection confirmation has begun.'], 422);
            }

            if ($tx) {
                $pdo->prepare("UPDATE DonationTransactions SET transaction_status = 'Cancelled', summary_notes = 'Cancelled by recipient before pickup.' WHERE transaction_id = ?")
                    ->execute([(int)$tx['transaction_id']]);
            }

            // Restore reserved quantity
            if ($don) {
                $restored = min((float)$don['total_quantity'], (float)$don['remaining_quantity'] + (float)$req['requested_quantity']);
                $pdo->prepare('UPDATE FoodDonations SET remaining_quantity = ? WHERE donation_id = ?')
                    ->execute([$restored, (int)$don['donation_id']]);
            }
        }

        $pdo->prepare("UPDATE CollectionRequests SET status = 'Cancelled' WHERE request_id = ?")->execute([$requestId]);

        if ($don) {
            recalculate_donation_status($pdo, (int)$don['donation_id']);
            create_notification(
                $pdo,
                (int)$don['donor_id'],
                'Collection Request Cancelled',
                "Request {$req['reference_number']} for {$don['food_name']} was cancelled by the recipient.",
                'requests.php'
            );
        }

        $pdo->commit();
        json_response(['success' => true, 'message' => 'Collection request cancelled successfully.']);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        json_response(['success' => false, 'message' => 'Failed to cancel collection request.'], 500);
    }
}

json_response(['success' => false, 'message' => 'Invalid request action.'], 400);
