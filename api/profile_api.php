<?php
/**
 * User Profile, Password & Notifications API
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
$uid = (int)$user['user_id'];
$action = $_POST['action'] ?? '';

if ($action === 'update_profile') {
    $fullName = sanitize_text($_POST['full_name'] ?? '');
    $phone    = sanitize_text($_POST['phone'] ?? '');
    $address  = sanitize_multiline($_POST['address'] ?? '');
    $city     = sanitize_text($_POST['city'] ?? '');
    $orgName  = sanitize_text($_POST['organisation_name'] ?? '');
    $regNum   = sanitize_text($_POST['registration_number'] ?? '');

    if (mb_strlen($fullName) < 2) {
        json_response(['success' => false, 'message' => 'Full name must be at least 2 characters.'], 422);
    }
    if (!validate_mobile_number($phone)) {
        json_response(['success' => false, 'message' => 'Please enter a valid mobile number.'], 422);
    }
    if (mb_strlen($address) < 5) {
        json_response(['success' => false, 'message' => 'Please enter a complete address.'], 422);
    }

    try {
        $pdo->beginTransaction();

        $pdo->prepare('UPDATE Users SET full_name = ?, phone = ?, address = ? WHERE user_id = ?')
            ->execute([$fullName, $phone, $address, $uid]);

        if ($user['user_type'] === 'donor') {
            $donorCat = $_POST['donor_category'] ?? 'individual';
            if (!in_array($donorCat, ['restaurant', 'hotel', 'supermarket', 'event_organiser', 'individual'], true)) {
                $donorCat = 'individual';
            }
            $defaultPickup = sanitize_multiline($_POST['default_pickup_address'] ?? $address);
            $pdo->prepare('
                INSERT INTO DonorProfiles (user_id, donor_category, organisation_name, registration_number, default_pickup_address, city)
                VALUES (?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    donor_category = VALUES(donor_category),
                    organisation_name = VALUES(organisation_name),
                    registration_number = VALUES(registration_number),
                    default_pickup_address = VALUES(default_pickup_address),
                    city = VALUES(city)
            ')->execute([$uid, $donorCat, $orgName ?: null, $regNum ?: null, $defaultPickup, $city ?: null]);
        } elseif (in_array($user['user_type'], ['ngo', 'recipient'], true)) {
            $capacity = isset($_POST['serving_capacity']) && $_POST['serving_capacity'] !== ''
                ? max(1, (int)$_POST['serving_capacity'])
                : null;
            $pdo->prepare('
                UPDATE RecipientProfiles
                SET organisation_name = COALESCE(?, organisation_name),
                    city = ?,
                    serving_capacity = ?
                WHERE user_id = ?
            ')->execute([$orgName !== '' ? $orgName : null, $city ?: null, $capacity, $uid]);
        }

        $pdo->commit();
        unset($_SESSION['user_cache'], $_SESSION['user_cache_ts']);
        json_response(['success' => true, 'message' => 'Profile updated successfully.']);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Profile update error: ' . $e->getMessage());
        json_response(['success' => false, 'message' => 'Could not update profile.'], 500);
    }
}

if ($action === 'change_password') {
    $currentPass = $_POST['current_password'] ?? '';
    $newPass     = $_POST['new_password'] ?? '';
    $confirmPass = $_POST['confirm_password'] ?? '';

    if ($currentPass === '' || strlen($newPass) < 8) {
        json_response(['success' => false, 'message' => 'New password must be at least 8 characters long.'], 422);
    }
    if ($newPass !== $confirmPass) {
        json_response(['success' => false, 'message' => 'New passwords do not match.'], 422);
    }

    $stmt = $pdo->prepare('SELECT password_hash FROM Users WHERE user_id = ? LIMIT 1');
    $stmt->execute([$uid]);
    $row = $stmt->fetch();

    if (!$row || !password_verify($currentPass, $row['password_hash'])) {
        json_response(['success' => false, 'message' => 'Current password is incorrect.'], 401);
    }

    $hash = password_hash($newPass, PASSWORD_DEFAULT);
    $pdo->prepare('UPDATE Users SET password_hash = ? WHERE user_id = ?')->execute([$hash, $uid]);

    json_response(['success' => true, 'message' => 'Password changed successfully.']);
}

if ($action === 'mark_notifications_read') {
    $pdo->prepare('UPDATE Notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0')->execute([$uid]);
    json_response(['success' => true, 'message' => 'All notifications marked as read.']);
}

json_response(['success' => false, 'message' => 'Invalid profile action.'], 400);
