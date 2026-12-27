<?php
/**
 * RePlate Core Utilities, Validation, Uploads & Status Sync Helpers
 */

require_once __DIR__ . '/../config/database.php';

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function json_response(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

function sanitize_text(?string $value): string
{
    return trim(preg_replace('/\s+/u', ' ', strip_tags((string)$value)) ?? '');
}

function sanitize_multiline(?string $value): string
{
    return trim(strip_tags((string)$value));
}

function validate_email_address(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false && strlen($email) <= 191;
}

function validate_mobile_number(string $phone): bool
{
    $digits = preg_replace('/[\s\-\+\(\)]/', '', $phone);
    return preg_match('/^[0-9]{7,15}$/', $digits) === 1;
}

function parse_datetime_input(?string $input): ?DateTimeImmutable
{
    if (!$input) {
        return null;
    }
    $input = trim($input);
    $formats = ['Y-m-d\TH:i', 'Y-m-d H:i:s', 'Y-m-d H:i', DateTimeInterface::ATOM];
    foreach ($formats as $fmt) {
        $dt = DateTimeImmutable::createFromFormat($fmt, $input);
        if ($dt !== false) {
            return $dt;
        }
    }
    try {
        return new DateTimeImmutable($input);
    } catch (Throwable $e) {
        return null;
    }
}

function format_datetime_display(?string $dtString, string $format = 'd M Y, h:i A'): string
{
    if (!$dtString) {
        return '—';
    }
    try {
        return (new DateTimeImmutable($dtString))->format($format);
    } catch (Throwable $e) {
        return e($dtString);
    }
}

function format_qty($qty, string $unit = ''): string
{
    $num = (float)$qty;
    $formatted = (fmod($num, 1.0) === 0.0) ? number_format($num, 0) : rtrim(rtrim(number_format($num, 2), '0'), '.');
    return $unit !== '' ? $formatted . ' ' . $unit : $formatted;
}

function generate_reference(string $prefix): string
{
    $datePart = date('Ymd');
    $randPart = strtoupper(bin2hex(random_bytes(3)));
    return sprintf('%s-%s-%s', $prefix, $datePart, $randPart);
}

function food_categories(): array
{
    return [
        'Cooked Food',
        'Packaged Food',
        'Fruits',
        'Vegetables',
        'Bakery Items',
        'Dairy & Beverages',
        'Grains & Staples',
        'Other',
    ];
}

function food_units(): array
{
    return [
        'Servings',
        'Meals',
        'Kg',
        'Grams',
        'Litres',
        'Packets',
        'Boxes',
        'Loaves',
        'Trays',
        'Plates',
    ];
}

function status_badge_class(string $status): string
{
    return match ($status) {
        'Available', 'Approved', 'Completed', 'verified', 'Resolved', 'active' => 'badge-success',
        'Pending', 'Requested', 'Partially Collected', 'In Progress', 'In Review', 'pending' => 'badge-warning',
        'Expired', 'Rejected', 'Cancelled', 'Removed', 'suspended', 'rejected', 'Dismissed' => 'badge-danger',
        'Open' => 'badge-info',
        default => 'badge-neutral',
    };
}

function role_label(string $role): string
{
    return match ($role) {
        'donor' => 'Food Donor',
        'ngo' => 'NGO / Charity',
        'recipient' => 'Recipient',
        'admin' => 'Administrator',
        default => ucfirst($role),
    };
}

/**
 * Automatically transitions donations past expiry_datetime to Expired
 * and rejects still-pending collection requests on expired listings.
 */
function sync_expired_donations(PDO $pdo): void
{
    try {
        $pdo->exec("
            UPDATE FoodDonations
            SET status = 'Expired'
            WHERE expiry_datetime <= NOW()
              AND status IN ('Available', 'Requested', 'Partially Collected')
        ");

        $pdo->exec("
            UPDATE CollectionRequests cr
            INNER JOIN FoodDonations fd ON fd.donation_id = cr.donation_id
            SET cr.status = 'Rejected',
                cr.donor_remarks = COALESCE(cr.donor_remarks, 'Automatically closed: food listing expired.'),
                cr.reviewed_at = NOW()
            WHERE fd.status = 'Expired'
              AND cr.status = 'Pending'
        ");
    } catch (Throwable $e) {
        error_log('sync_expired_donations error: ' . $e->getMessage());
    }
}

/**
 * Recalculates a donation's status based on remaining quantity, active transactions, and requests.
 */
function recalculate_donation_status(PDO $pdo, int $donationId): string
{
    $stmt = $pdo->prepare('
        SELECT total_quantity, remaining_quantity, expiry_datetime, status
        FROM FoodDonations
        WHERE donation_id = ?
        LIMIT 1
    ');
    $stmt->execute([$donationId]);
    $don = $stmt->fetch();
    if (!$don) {
        return 'Available';
    }

    if ($don['status'] === 'Removed') {
        return 'Removed';
    }

    $now = new DateTimeImmutable('now');
    $exp = new DateTimeImmutable($don['expiry_datetime']);
    if ($exp <= $now && (float)$don['remaining_quantity'] > 0) {
        $pdo->prepare("UPDATE FoodDonations SET status = 'Expired' WHERE donation_id = ?")->execute([$donationId]);
        return 'Expired';
    }

    $rem = (float)$don['remaining_quantity'];
    $tot = (float)$don['total_quantity'];

    $txStmt = $pdo->prepare("
        SELECT
            SUM(CASE WHEN transaction_status = 'In Progress' THEN 1 ELSE 0 END) AS in_progress_cnt,
            SUM(CASE WHEN transaction_status = 'Completed' THEN 1 ELSE 0 END) AS completed_cnt
        FROM DonationTransactions
        WHERE donation_id = ?
    ");
    $txStmt->execute([$donationId]);
    $txCounts = $txStmt->fetch() ?: ['in_progress_cnt' => 0, 'completed_cnt' => 0];

    $reqStmt = $pdo->prepare("SELECT COUNT(*) FROM CollectionRequests WHERE donation_id = ? AND status = 'Pending'");
    $reqStmt->execute([$donationId]);
    $pendingCnt = (int)$reqStmt->fetchColumn();

    $inProgress = (int)($txCounts['in_progress_cnt'] ?? 0);
    $completed  = (int)($txCounts['completed_cnt'] ?? 0);

    if ($rem <= 0.0001) {
        $newStatus = ($inProgress > 0) ? 'Partially Collected' : 'Completed';
    } elseif ($rem < $tot || $inProgress > 0 || $completed > 0) {
        $newStatus = 'Partially Collected';
    } elseif ($pendingCnt > 0) {
        $newStatus = 'Requested';
    } else {
        $newStatus = 'Available';
    }

    $pdo->prepare('UPDATE FoodDonations SET status = ? WHERE donation_id = ?')->execute([$newStatus, $donationId]);
    return $newStatus;
}

function create_notification(PDO $pdo, int $userId, string $title, string $message, ?string $link = null): void
{
    try {
        $stmt = $pdo->prepare('
            INSERT INTO Notifications (user_id, title, message, link)
            VALUES (?, ?, ?, ?)
        ');
        $stmt->execute([$userId, mb_substr($title, 0, 160), mb_substr($message, 0, 500), $link]);
    } catch (Throwable $e) {
        error_log('create_notification error: ' . $e->getMessage());
    }
}

function get_unread_notification_count(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM Notifications WHERE user_id = ? AND is_read = 0');
    $stmt->execute([$userId]);
    return (int)$stmt->fetchColumn();
}

/**
 * Safe file upload handler with MIME type verification.
 */
function handle_file_upload(array $file, string $targetDir, string $relativeSubdir, array $allowedMimes, int $maxBytes, string $prefix): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['success' => true, 'path' => null];
    }

    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['success' => false, 'error' => 'File upload failed with error code ' . $file['error']];
    }

    if (($file['size'] ?? 0) > $maxBytes) {
        $mb = round($maxBytes / (1024 * 1024), 1);
        return ['success' => false, 'error' => "File exceeds maximum allowed size of {$mb} MB."];
    }

    if (!is_uploaded_file($file['tmp_name'])) {
        return ['success' => false, 'error' => 'Invalid file upload source.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    if (!isset($allowedMimes[$mime])) {
        return ['success' => false, 'error' => 'Unsupported file format. Allowed: ' . implode(', ', array_unique(array_values($allowedMimes)))];
    }

    if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
        return ['success' => false, 'error' => 'Failed to create upload directory.'];
    }

    $ext = $allowedMimes[$mime];
    $filename = sprintf('%s_%s_%s.%s', $prefix, date('YmdHis'), bin2hex(random_bytes(5)), $ext);
    $destPath = rtrim($targetDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        return ['success' => false, 'error' => 'Could not save uploaded file to server storage.'];
    }

    return [
        'success' => true,
        'path'    => trim($relativeSubdir, '/') . '/' . $filename,
    ];
}

function donation_image_url(?string $imagePath): string
{
    if ($imagePath && is_file(REPLATE_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $imagePath))) {
        return url($imagePath);
    }
    return url('assets/images/placeholder-food.svg');
}

function time_remaining_label(string $expiryDatetime): string
{
    $now = new DateTimeImmutable('now');
    $exp = new DateTimeImmutable($expiryDatetime);
    if ($exp <= $now) {
        return 'Expired';
    }
    $diff = $now->diff($exp);
    if ($diff->days > 0) {
        return $diff->days . 'd ' . $diff->h . 'h left';
    }
    if ($diff->h > 0) {
        return $diff->h . 'h ' . $diff->i . 'm left';
    }
    return max(1, $diff->i) . 'm left';
}
