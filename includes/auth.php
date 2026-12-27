<?php
/**
 * RePlate Authentication, Session & Role-Based Access Control
 */

require_once __DIR__ . '/../config/database.php';

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf_token(?string $token): bool
{
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

function is_ajax_request(): bool
{
    return (
        (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
        || (isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'))
        || str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/')
    );
}

function current_user(bool $refresh = false): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }

    if (!$refresh && !empty($_SESSION['user_cache']) && (time() - ($_SESSION['user_cache_ts'] ?? 0)) < 30) {
        return $_SESSION['user_cache'];
    }

    $pdo = get_db_connection();
    $stmt = $pdo->prepare('
        SELECT u.user_id, u.full_name, u.email, u.phone, u.address, u.user_type, u.status, u.created_at,
               dp.donor_category, dp.organisation_name AS donor_org_name, dp.city AS donor_city,
               rp.organisation_name AS recipient_org_name, rp.organisation_type,
               rp.verification_status, rp.city AS recipient_city
        FROM Users u
        LEFT JOIN DonorProfiles dp ON dp.user_id = u.user_id
        LEFT JOIN RecipientProfiles rp ON rp.user_id = u.user_id
        WHERE u.user_id = ?
        LIMIT 1
    ');
    $stmt->execute([(int)$_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user || $user['status'] === 'suspended') {
        logout_user();
        return null;
    }

    $_SESSION['user_cache'] = $user;
    $_SESSION['user_cache_ts'] = time();
    return $user;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function has_role(string ...$roles): bool
{
    $user = current_user();
    if (!$user) {
        return false;
    }
    return in_array($user['user_type'], $roles, true);
}

function is_ngo_verified(array $user): bool
{
    if ($user['user_type'] !== 'ngo') {
        return true;
    }
    return ($user['verification_status'] ?? '') === 'verified';
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$user['user_id'];
    $_SESSION['user_type'] = $user['user_type'];
    unset($_SESSION['user_cache'], $_SESSION['user_cache_ts']);
    csrf_token();
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

function require_login(): array
{
    $user = current_user(true);
    if (!$user) {
        if (is_ajax_request()) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Authentication required. Please log in.']);
            exit;
        }
        $_SESSION['flash'] = ['type' => 'warning', 'message' => 'Please sign in to access that page.'];
        header('Location: ' . url('login.php'));
        exit;
    }
    return $user;
}

function require_role(string ...$roles): array
{
    $user = require_login();
    if (!in_array($user['user_type'], $roles, true)) {
        if (is_ajax_request()) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Access denied for your account role.']);
            exit;
        }
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'You do not have permission to access that section.'];
        header('Location: ' . url('index.php'));
        exit;
    }
    return $user;
}
