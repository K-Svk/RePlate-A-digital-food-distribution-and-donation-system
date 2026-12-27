<?php
/**
 * RePlate Database Installer & Demo Seeder
 * Run via CLI (`php database/install.php`) or browser once to initialize tables & demo accounts.
 */

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/functions.php';

$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = getenv('DB_PORT') ?: '3306';
$db   = getenv('DB_NAME') ?: 'RePlate';
$user = getenv('DB_USER') ?: 'root';
$pass = getenv('DB_PASS') !== false ? getenv('DB_PASS') : '';

$mysqlUrl = getenv('MYSQL_URL') ?: getenv('DATABASE_URL');
if ($mysqlUrl && str_starts_with($mysqlUrl, 'mysql')) {
    $parts = parse_url($mysqlUrl);
    if ($parts !== false) {
        $host = $parts['host'] ?? $host;
        $port = isset($parts['port']) ? (string)$parts['port'] : $port;
        $db   = isset($parts['path']) ? ltrim($parts['path'], '/') : $db;
        $user = isset($parts['user']) ? urldecode($parts['user']) : $user;
        $pass = isset($parts['pass']) ? urldecode($parts['pass']) : $pass;
    }
}

$isCli = PHP_SAPI === 'cli';

function out_line(string $msg, bool $isCli): void
{
    echo $isCli ? $msg . PHP_EOL : '<p>' . htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') . '</p>';
}

if (!$isCli) {
    echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>RePlate Setup</title></head><body style="font-family:system-ui;max-width:720px;margin:40px auto;padding:20px;"><h1>RePlate Database Setup</h1>';
}

try {
    $pdo = new PDO(
        sprintf('mysql:host=%s;port=%s;charset=utf8mb4', $host, $port),
        $user,
        $pass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$db}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `{$db}`");

    $hasUsersTable = $pdo->query("SHOW TABLES LIKE 'Users'")->fetchColumn();
    if (!$hasUsersTable) {
        $schemaSql = file_get_contents(__DIR__ . '/schema.sql');
        // Remove CREATE DATABASE / USE lines if custom DB name is configured
        $schemaSql = preg_replace('/^CREATE DATABASE.*?;\s*/mi', '', $schemaSql);
        $schemaSql = preg_replace('/^USE\s+`?RePlate`?\s*;\s*/mi', '', $schemaSql);
        $pdo->exec($schemaSql);
        out_line('Schema tables created successfully.', $isCli);
    } else {
        out_line('Schema tables already exist.', $isCli);
    }

    $userCount = (int)$pdo->query('SELECT COUNT(*) FROM Users')->fetchColumn();
    if ($userCount === 0) {
        $pdo->beginTransaction();
        $demoHash = password_hash('RePlate@123', PASSWORD_DEFAULT);

        // 1. Users
        $insUser = $pdo->prepare('
            INSERT INTO Users (full_name, email, phone, address, password_hash, user_type, status)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ');

        $insUser->execute(['Priya Sharma', 'admin@replate.org', '+91 9800000001', 'RePlate HQ, Indiranagar, Bengaluru', $demoHash, 'admin', 'active']);
        $adminId = (int)$pdo->lastInsertId();

        $insUser->execute(['Aarav Mehta', 'donor@greenbistro.com', '+91 9845011223', '42 MG Road, Indiranagar, Bengaluru', $demoHash, 'donor', 'active']);
        $donor1Id = (int)$pdo->lastInsertId();

        $insUser->execute(['Meera Nair', 'events@grandpalacehotel.com', '+91 9845022334', '18 Residency Road, Bengaluru', $demoHash, 'donor', 'active']);
        $donor2Id = (int)$pdo->lastInsertId();

        $insUser->execute(['HopePlate Foundation', 'ngo@hopeplate.org', '+91 9845033445', '77 Koramangala 4th Block, Bengaluru', $demoHash, 'ngo', 'active']);
        $ngo1Id = (int)$pdo->lastInsertId();

        $insUser->execute(['Annadanam Trust', 'ngo@annadanam.org', '+91 9845044556', '12 Jayanagar 3rd Block, Bengaluru', $demoHash, 'ngo', 'active']);
        $ngo2Id = (int)$pdo->lastInsertId();

        $insUser->execute(['Rohan Verma', 'recipient@communitycare.org', '+91 9845055667', '9 Whitefield Main Road, Bengaluru', $demoHash, 'recipient', 'active']);
        $recId = (int)$pdo->lastInsertId();

        // 2. Donor & Recipient Profiles
        $pdo->prepare('INSERT INTO DonorProfiles (user_id, donor_category, organisation_name, registration_number, default_pickup_address, city) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$donor1Id, 'restaurant', 'Green Bistro Kitchen', 'FSSAI-212240190011', '42 MG Road, Indiranagar, Bengaluru', 'Bengaluru']);
        $pdo->prepare('INSERT INTO DonorProfiles (user_id, donor_category, organisation_name, registration_number, default_pickup_address, city) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$donor2Id, 'hotel', 'Grand Palace Hotel & Banquets', 'FSSAI-212240190088', '18 Residency Road, Bengaluru', 'Bengaluru']);

        $pdo->prepare('INSERT INTO RecipientProfiles (user_id, organisation_name, organisation_type, registration_number, verification_status, verified_by, verified_at, city, serving_capacity) VALUES (?, ?, ?, ?, ?, ?, NOW(), ?, ?)')
            ->execute([$ngo1Id, 'HopePlate Foundation', 'ngo', 'NGO-KA-2021-4892', 'verified', $adminId, 'Bengaluru', 350]);
        $pdo->prepare('INSERT INTO RecipientProfiles (user_id, organisation_name, organisation_type, registration_number, verification_status, city, serving_capacity) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$ngo2Id, 'Annadanam Trust', 'charity', 'NGO-KA-2024-9910', 'pending', 'Bengaluru', 200]);
        $pdo->prepare('INSERT INTO RecipientProfiles (user_id, organisation_name, organisation_type, verification_status, city, serving_capacity) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$recId, 'Community Care Group', 'individual', 'not_required', 'Bengaluru', 30]);

        // 3. Food Donations
        $insDon = $pdo->prepare('
            INSERT INTO FoodDonations (
                reference_number, donor_id, food_name, category, description,
                total_quantity, remaining_quantity, unit, preparation_datetime,
                expiry_datetime, storage_conditions, pickup_address, city, donor_contact, status, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ');

        $now = new DateTimeImmutable('now');
        $insDon->execute([
            'RP-DON-2026-1001', $donor1Id, 'Fresh Vegetable Biryani & Raita Trays', 'Cooked Food',
            'Freshly prepared vegetarian dum biryani packed in food-grade insulated trays with onion raita.',
            60, 60, 'Meals',
            $now->modify('-2 hours')->format('Y-m-d H:i:s'),
            $now->modify('+8 hours')->format('Y-m-d H:i:s'),
            'Hot-held above 60C in sealed stainless containers',
            '42 MG Road, Indiranagar, Bengaluru', 'Bengaluru', '+91 9845011223', 'Available',
            $now->modify('-1 hour')->format('Y-m-d H:i:s'),
        ]);
        $don1Id = (int)$pdo->lastInsertId();

        $insDon->execute([
            'RP-DON-2026-1002', $donor2Id, 'Artisan Whole Wheat Loaves & Croissants', 'Bakery Items',
            'Unsold same-day baked multigrain bread loaves and plain croissants, individually wrapped.',
            45, 25, 'Loaves',
            $now->modify('-4 hours')->format('Y-m-d H:i:s'),
            $now->modify('+18 hours')->format('Y-m-d H:i:s'),
            'Dry cool pantry storage, sealed bakery crates',
            '18 Residency Road, Bengaluru', 'Bengaluru', '+91 9845022334', 'Partially Collected',
            $now->modify('-3 hours')->format('Y-m-d H:i:s'),
        ]);
        $don2Id = (int)$pdo->lastInsertId();

        $insDon->execute([
            'RP-DON-2026-1003', $donor1Id, 'Sealed Seasonal Fruit & Juice Packs', 'Fruits',
            'Washed apples, bananas, and unopened tetra-pack fruit juices from corporate breakfast.',
            30, 30, 'Boxes',
            $now->modify('-3 hours')->format('Y-m-d H:i:s'),
            $now->modify('+36 hours')->format('Y-m-d H:i:s'),
            'Refrigerated at 4C in ventilated produce boxes',
            '42 MG Road, Indiranagar, Bengaluru', 'Bengaluru', '+91 9845011223', 'Requested',
            $now->modify('-2 hours')->format('Y-m-d H:i:s'),
        ]);
        $don3Id = (int)$pdo->lastInsertId();

        $insDon->execute([
            'RP-DON-2026-1004', $donor2Id, 'Banquet Paneer Curry & Jeera Rice', 'Cooked Food',
            'Surplus vegetarian banquet catering meal packs, hygienic foil-sealed portions.',
            50, 0, 'Servings',
            $now->modify('-2 days')->format('Y-m-d H:i:s'),
            $now->modify('-1 day')->format('Y-m-d H:i:s'),
            'Refrigerated until pickup',
            '18 Residency Road, Bengaluru', 'Bengaluru', '+91 9845022334', 'Completed',
            $now->modify('-2 days')->format('Y-m-d H:i:s'),
        ]);
        $don4Id = (int)$pdo->lastInsertId();

        $insDon->execute([
            'RP-DON-2026-1005', $donor1Id, 'Evening Sandwich Platters', 'Cooked Food',
            'Assorted grilled vegetable sandwiches from evening cafe service.',
            20, 20, 'Plates',
            $now->modify('-18 hours')->format('Y-m-d H:i:s'),
            $now->modify('-2 hours')->format('Y-m-d H:i:s'),
            'Chilled display cabinet',
            '42 MG Road, Indiranagar, Bengaluru', 'Bengaluru', '+91 9845011223', 'Expired',
            $now->modify('-18 hours')->format('Y-m-d H:i:s'),
        ]);

        // 4. Collection Requests & Transactions
        $insReq = $pdo->prepare('
            INSERT INTO CollectionRequests (
                reference_number, donation_id, recipient_id, requested_quantity,
                organisation_or_recipient_name, contact_number, preferred_pickup_datetime,
                additional_instructions, status, donor_remarks, reviewed_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ');

        $insReq->execute([
            'RP-REQ-2026-2001', $don2Id, $ngo1Id, 20,
            'HopePlate Foundation', '+91 9845033445',
            $now->modify('+2 hours')->format('Y-m-d H:i:s'),
            'Van arriving at service gate.', 'Approved', 'Ready at loading bay.', $now->modify('-1 hour')->format('Y-m-d H:i:s'),
        ]);
        $req1Id = (int)$pdo->lastInsertId();

        $insReq->execute([
            'RP-REQ-2026-2002', $don3Id, $recId, 10,
            'Community Care Group', '+91 9845055667',
            $now->modify('+4 hours')->format('Y-m-d H:i:s'),
            'Will carry insulated cooler bags.', 'Pending', null, null,
        ]);

        $insReq->execute([
            'RP-REQ-2026-2003', $don4Id, $ngo1Id, 50,
            'HopePlate Foundation', '+91 9845033445',
            $now->modify('-36 hours')->format('Y-m-d H:i:s'),
            'Evening shelter distribution.', 'Completed', 'Picked up on schedule.', $now->modify('-40 hours')->format('Y-m-d H:i:s'),
        ]);
        $req3Id = (int)$pdo->lastInsertId();

        // Transactions
        $pdo->prepare('
            INSERT INTO DonationTransactions (
                transaction_code, request_id, donation_id, donor_id, recipient_id,
                collected_quantity, donor_handover_confirmed, donor_confirmed_at,
                recipient_collection_confirmed, recipient_confirmed_at,
                transaction_status, summary_notes, completed_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ')->execute([
            'RP-TX-2026-3001', $req1Id, $don2Id, $donor2Id, $ngo1Id,
            20, 1, $now->modify('-20 minutes')->format('Y-m-d H:i:s'),
            0, null, 'In Progress', 'Donor: Handed over 20 loaves at Gate 2.', null,
        ]);

        $pdo->prepare('
            INSERT INTO DonationTransactions (
                transaction_code, request_id, donation_id, donor_id, recipient_id,
                collected_quantity, donor_handover_confirmed, donor_confirmed_at,
                recipient_collection_confirmed, recipient_confirmed_at,
                transaction_status, summary_notes, completed_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ')->execute([
            'RP-TX-2026-3002', $req3Id, $don4Id, $donor2Id, $ngo1Id,
            50, 1, $now->modify('-35 hours')->format('Y-m-d H:i:s'),
            1, $now->modify('-34 hours')->format('Y-m-d H:i:s'),
            'Completed', 'Delivered to Indiranagar night shelter.', $now->modify('-34 hours')->format('Y-m-d H:i:s'),
        ]);

        // Complaint & Notification
        $pdo->prepare('
            INSERT INTO Complaints (ticket_number, reporter_id, donation_id, subject, category, description, status)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ')->execute([
            'RP-CMP-2026-4001', $ngo1Id, $don1Id, 'Clarification on pickup gate timings',
            'Platform Issue', 'Requesting donors to include loading bay gate timings in pickup instructions.', 'Open',
        ]);

        create_notification($pdo, $ngo1Id, 'Handover Confirmed by Donor', 'Grand Palace Hotel confirmed handover for RP-TX-2026-3001. Confirm collection upon arrival.', 'tracking.php');
        create_notification($pdo, $donor1Id, 'New Collection Request', 'Community Care Group requested 10 Boxes of Sealed Seasonal Fruit & Juice Packs.', 'requests.php');
        create_notification($pdo, $adminId, 'Pending NGO Verification', 'Annadanam Trust (NGO-KA-2024-9910) is awaiting verification review.', 'admin.php?tab=verification');

        $pdo->commit();
        out_line('Demo users, donations, requests, transactions, and notifications seeded successfully! (Password for all demo accounts: RePlate@123)', $isCli);
    } else {
        out_line('Database already contains users; skipping seed.', $isCli);
    }
} catch (Throwable $e) {
    out_line('Setup error: ' . $e->getMessage(), $isCli);
    if (!$isCli) {
        http_response_code(500);
    } else {
        exit(1);
    }
}

if (!$isCli) {
    echo '<p><a href="../index.php">Go to RePlate Dashboard &rarr;</a></p></body></html>';
}
