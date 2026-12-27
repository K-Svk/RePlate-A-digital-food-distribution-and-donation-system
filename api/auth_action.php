<?php
/**
 * Authentication API: Registration & Login
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$csrf = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
if (!verify_csrf_token($csrf)) {
    json_response(['success' => false, 'message' => 'Invalid security token. Please refresh and try again.'], 403);
}

$action = $_POST['action'] ?? '';
$pdo = get_db_connection();

if ($action === 'login') {
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    if (!validate_email_address($email) || $password === '') {
        json_response(['success' => false, 'message' => 'Please enter a valid email address and password.'], 422);
    }

    $stmt = $pdo->prepare('SELECT * FROM Users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        json_response(['success' => false, 'message' => 'Invalid email or password.'], 401);
    }

    if ($user['status'] === 'suspended') {
        json_response(['success' => false, 'message' => 'Your account has been suspended. Please contact an administrator.'], 403);
    }

    login_user($user);
    $redirect = ($user['user_type'] === 'admin') ? url('admin.php') : url('index.php');

    json_response([
        'success'  => true,
        'message'  => 'Welcome back, ' . $user['full_name'] . '!',
        'redirect' => $redirect,
    ]);
}

if ($action === 'register') {
    $fullName = sanitize_text($_POST['full_name'] ?? '');
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $phone    = sanitize_text($_POST['phone'] ?? '');
    $address  = sanitize_multiline($_POST['address'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';
    $userType = $_POST['user_type'] ?? '';
    $city     = sanitize_text($_POST['city'] ?? '');

    $allowedTypes = ['donor', 'ngo', 'recipient'];
    if (!in_array($userType, $allowedTypes, true)) {
        json_response(['success' => false, 'message' => 'Please select a valid user type (Donor, NGO, or Recipient).'], 422);
    }

    if (mb_strlen($fullName) < 2) {
        json_response(['success' => false, 'message' => 'Full name / Organisation name must be at least 2 characters.'], 422);
    }
    if (!validate_email_address($email)) {
        json_response(['success' => false, 'message' => 'Please enter a valid email address.'], 422);
    }
    if (!validate_mobile_number($phone)) {
        json_response(['success' => false, 'message' => 'Please enter a valid mobile number (7 to 15 digits).'], 422);
    }
    if (mb_strlen($address) < 5) {
        json_response(['success' => false, 'message' => 'Please provide a complete address.'], 422);
    }
    if (strlen($password) < 8) {
        json_response(['success' => false, 'message' => 'Password must be at least 8 characters long.'], 422);
    }
    if ($password !== $confirm) {
        json_response(['success' => false, 'message' => 'Passwords do not match.'], 422);
    }

    // Check duplicate email
    $check = $pdo->prepare('SELECT user_id FROM Users WHERE email = ? LIMIT 1');
    $check->execute([$email]);
    if ($check->fetch()) {
        json_response(['success' => false, 'message' => 'An account with this email address already exists.'], 409);
    }

    // Role-specific validations and file upload for NGOs
    $orgName = sanitize_text($_POST['organisation_name'] ?? '');
    $regNumber = sanitize_text($_POST['registration_number'] ?? '');
    $docPath = null;

    if ($userType === 'ngo') {
        if ($orgName === '') {
            $orgName = $fullName;
        }
        if ($regNumber === '') {
            json_response(['success' => false, 'message' => 'Organisation registration number is required for NGO accounts.'], 422);
        }
        if (empty($_FILES['verification_doc']) || $_FILES['verification_doc']['error'] === UPLOAD_ERR_NO_FILE) {
            json_response(['success' => false, 'message' => 'Please upload a verification document (PDF, JPG, or PNG) for NGO registration.'], 422);
        }

        $upload = handle_file_upload(
            $_FILES['verification_doc'],
            UPLOAD_DOCS_DIR,
            'uploads/docs',
            [
                'application/pdf' => 'pdf',
                'image/jpeg'      => 'jpg',
                'image/png'       => 'png',
            ],
            MAX_DOC_FILE_BYTES,
            'ngo_doc'
        );
        if (!$upload['success']) {
            json_response(['success' => false, 'message' => $upload['error']], 422);
        }
        $docPath = $upload['path'];
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    try {
        $pdo->beginTransaction();

        $userStmt = $pdo->prepare('
            INSERT INTO Users (full_name, email, phone, address, password_hash, user_type, status)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ');
        $userStmt->execute([$fullName, $email, $phone, $address, $passwordHash, $userType, 'active']);
        $newUserId = (int)$pdo->lastInsertId();

        if ($userType === 'donor') {
            $donorCat = $_POST['donor_category'] ?? 'individual';
            if (!in_array($donorCat, ['restaurant', 'hotel', 'supermarket', 'event_organiser', 'individual'], true)) {
                $donorCat = 'individual';
            }
            $donorOrg = $orgName !== '' ? $orgName : ($donorCat !== 'individual' ? $fullName : null);
            $dpStmt = $pdo->prepare('
                INSERT INTO DonorProfiles (user_id, donor_category, organisation_name, registration_number, default_pickup_address, city)
                VALUES (?, ?, ?, ?, ?, ?)
            ');
            $dpStmt->execute([$newUserId, $donorCat, $donorOrg, $regNumber ?: null, $address, $city ?: null]);
        } else {
            $orgType = $userType === 'ngo'
                ? ($_POST['organisation_type'] ?? 'ngo')
                : 'individual';
            if (!in_array($orgType, ['ngo', 'charity', 'shelter', 'community_kitchen', 'individual'], true)) {
                $orgType = $userType === 'ngo' ? 'ngo' : 'individual';
            }
            $verStatus = ($userType === 'ngo') ? 'pending' : 'not_required';
            $capacity = isset($_POST['serving_capacity']) && $_POST['serving_capacity'] !== ''
                ? max(1, (int)$_POST['serving_capacity'])
                : null;

            $rpStmt = $pdo->prepare('
                INSERT INTO RecipientProfiles (
                    user_id, organisation_name, organisation_type, registration_number,
                    verification_doc_path, verification_status, city, serving_capacity
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ');
            $rpStmt->execute([
                $newUserId,
                $orgName ?: null,
                $orgType,
                $regNumber ?: null,
                $docPath,
                $verStatus,
                $city ?: null,
                $capacity,
            ]);

            if ($userType === 'ngo') {
                // Notify all admins of pending NGO verification
                $admins = $pdo->query("SELECT user_id FROM Users WHERE user_type = 'admin' AND status = 'active'")->fetchAll();
                foreach ($admins as $adm) {
                    create_notification(
                        $pdo,
                        (int)$adm['user_id'],
                        'New NGO Verification Request',
                        "{$orgName} ({$regNumber}) registered and requires document verification.",
                        'admin.php?tab=verification'
                    );
                }
            }
        }

        create_notification(
            $pdo,
            $newUserId,
            'Welcome to RePlate!',
            $userType === 'ngo'
                ? 'Your NGO account has been created and is awaiting administrator verification.'
                : 'Your RePlate account is active. Start reducing food waste today!',
            'index.php'
        );

        $pdo->commit();

        login_user([
            'user_id'   => $newUserId,
            'user_type' => $userType,
        ]);

        json_response([
            'success'  => true,
            'message'  => $userType === 'ngo'
                ? 'Registration successful! Your NGO verification is pending admin approval.'
                : 'Registration successful! Welcome to RePlate.',
            'redirect' => url('index.php'),
        ], 201);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Register error: ' . $e->getMessage());
        json_response(['success' => false, 'message' => 'Registration failed due to a server error. Please try again.'], 500);
    }
}

json_response(['success' => false, 'message' => 'Unknown authentication action.'], 400);
