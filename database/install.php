<?php
/**
 * Barangay360 installer
 * ------------------------------------------------------------------
 * Browser: http://localhost/barangay360/database/install.php
 * CLI:     php database/install.php
 *
 * Creates the database, imports the schema and seeds demonstration data.
 * Add ?reset=1 (or --reset) to drop and rebuild the application database.
 */

require_once dirname(__DIR__) . '/config/config.php';

$isCli = PHP_SAPI === 'cli';
$reset = isset($_GET['reset']) || in_array('--reset', $argv ?? [], true);
$config = require dirname(__DIR__) . '/config/database.php';

$log = [];
$error = null;
$seeded = false;

function splitStatements(string $sql): array
{
    $statements = [];
    $current = '';
    $inString = false;
    $quote = '';
    $len = strlen($sql);

    for ($i = 0; $i < $len; $i++) {
        $ch = $sql[$i];
        $next = $sql[$i + 1] ?? '';

        if (!$inString && $ch === '-' && $next === '-') {
            while ($i < $len && $sql[$i] !== "\n") {
                $i++;
            }
            $current .= "\n";
            continue;
        }
        if (!$inString && $ch === '#') {
            while ($i < $len && $sql[$i] !== "\n") {
                $i++;
            }
            $current .= "\n";
            continue;
        }
        if (!$inString && $ch === '/' && $next === '*') {
            $i += 2;
            while ($i < $len && !($sql[$i] === '*' && ($sql[$i + 1] ?? '') === '/')) {
                $i++;
            }
            $i++;
            continue;
        }
        if (!$inString && ($ch === "'" || $ch === '"')) {
            $inString = true;
            $quote = $ch;
            $current .= $ch;
            continue;
        }
        if ($inString) {
            if ($ch === '\\') {
                $current .= $ch . $next;
                $i++;
                continue;
            }
            if ($ch === $quote) {
                $inString = false;
            }
            $current .= $ch;
            continue;
        }
        if ($ch === ';') {
            $stmt = trim($current);
            if ($stmt !== '') {
                $statements[] = $stmt;
            }
            $current = '';
            continue;
        }
        $current .= $ch;
    }
    $stmt = trim($current);
    if ($stmt !== '') {
        $statements[] = $stmt;
    }
    return $statements;
}

try {
    $dsn = sprintf('mysql:host=%s;port=%s;charset=%s', $config['host'], $config['port'], $config['charset']);
    $pdo = new PDO($dsn, $config['user'], $config['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    $dbName = preg_replace('/[^A-Za-z0-9_]/', '', $config['name']) ?: 'barangay360';

    if ($reset) {
        $pdo->exec("DROP DATABASE IF EXISTS `{$dbName}`");
        $log[] = "Dropped existing database `{$dbName}`.";
    }

    $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `{$dbName}`");
    $log[] = "Database `{$dbName}` is ready.";

    // Schema
    $schema = file_get_contents(__DIR__ . '/schema.sql');
    if ($schema === false) {
        throw new RuntimeException('Unable to read database/schema.sql');
    }
    $statements = splitStatements($schema);
    foreach ($statements as $statement) {
        $pdo->exec($statement);
    }
    $log[] = count($statements) . ' schema statements executed.';

    $pdo->exec("INSERT INTO roles (name, slug, description) VALUES
        ('Administrator', 'admin', 'Full system access, user management and settings'),
        ('Barangay Staff', 'staff', 'Processes residents, requests, records and programs'),
        ('Barangay Captain', 'captain', 'Monitors operations and approves requests'),
        ('Resident', 'resident', 'Submits and tracks personal requests and complaints')
        ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description)");

    $roleIds = [];
    foreach ($pdo->query('SELECT id, slug FROM roles') as $row) {
        $roleIds[$row['slug']] = (int) $row['id'];
    }

    $existingUsers = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();

    if ($existingUsers === 0) {
        $seeded = true;

        // ---------------- Core accounts ----------------
        $users = [
            ['admin', 'admin@barangay360.test', 'Admin@12345', 'Maria', 'Santos', '09170000001'],
            ['staff', 'staff@barangay360.test', 'Staff@12345', 'Ana', 'Reyes', '09170000002'],
            ['captain', 'captain@barangay360.test', 'Captain@12345', 'Rodolfo', 'Salazar', '09170000003'],
        ];
        $userStmt = $pdo->prepare('INSERT INTO users (role_id, username, email, password_hash, first_name, last_name, phone, status, created_at)
                                   VALUES (?, ?, ?, ?, ?, ?, ?, "active", ?)');
        foreach ($users as $i => $u) {
            $userStmt->execute([
                $roleIds[$u[0]], $u[0], $u[1], password_hash($u[2], PASSWORD_DEFAULT),
                $u[3], $u[4], $u[5], date('Y-m-d H:i:s', strtotime('-' . (100 - $i * 10) . ' days')),
            ]);
        }
        $adminId = (int) $pdo->lastInsertId() - 2;
        $staffId = $adminId + 1;
        $captainId = $adminId + 2;

        // ---------------- Settings ----------------
        $settings = [
            'barangay_name'      => 'Barangay San Isidro',
            'municipality'       => 'City of San Fernando',
            'province'           => 'Pampanga',
            'address'            => 'Barangay Hall, 123 Mabini Street, San Isidro',
            'contact_number'     => '(045) 123-4567',
            'email'              => 'info@barangaysanisidro.gov.ph',
            'office_hours'       => 'Monday to Friday, 8:00 AM – 5:00 PM',
            'captain_name'       => 'Hon. Rodolfo M. Salazar',
            'secretary_name'     => 'Ms. Ana P. Reyes',
            'treasurer_name'     => 'Mr. Miguel T. Bautista',
            'certificate_intro'  => 'Republic of the Philippines',
            'system_tagline'     => 'Serving our community with transparency and care.',
            'demo_data'          => '1',
        ];
        $settingStmt = $pdo->prepare('INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?)
                                      ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
        foreach ($settings as $k => $v) {
            $settingStmt->execute([$k, $v]);
        }

        // ---------------- Households & residents ----------------
        $households = [
            'HH-001' => ['Purok 1', '123 Mabini Street, Purok 1', 'Juan S. Dela Cruz'],
            'HH-002' => ['Purok 2', '45 Rizal Avenue, Purok 2', 'Pedro R. Reyes'],
            'HH-003' => ['Purok 3', '8 Bonifacio Street, Purok 3', 'Rosa M. Santos'],
            'HH-004' => ['Purok 4', '21 Luna Street, Purok 4', 'Andres G. Bautista'],
            'HH-005' => ['Purok 5', '77 Aguinaldo Street, Purok 5', 'Ramon F. Garcia'],
            'HH-006' => ['Purok 6', '12 Quezon Street, Purok 6', 'Teresita N. Mendoza'],
            'HH-007' => ['Purok 2', '60 Rizal Avenue, Purok 2', 'Ricardo S. Villanueva'],
            'HH-008' => ['Purok 4', '35 Luna Street, Purok 4', 'Gabriel T. Aquino'],
            'HH-009' => ['Purok 1', '19 Mabini Street, Purok 1', 'Fernando C. Ramos'],
            'HH-010' => ['Purok 5', '88 Aguinaldo Street, Purok 5', 'Alfredo M. Castillo'],
            'HH-011' => ['Purok 3', '14 Bonifacio Street, Purok 3', 'Danilo A. Flores'],
            'HH-012' => ['Purok 6', '5 Quezon Street, Purok 6', 'Benjamin C. Navarro'],
        ];
        $householdStmt = $pdo->prepare('INSERT INTO households (household_number, purok, address, head_name) VALUES (?, ?, ?, ?)');
        $householdIds = [];
        foreach ($households as $number => $h) {
            $householdStmt->execute([$number, $h[0], $h[1], $h[2]]);
            $householdIds[$number] = (int) $pdo->lastInsertId();
        }

        $residentsSeed = [
            ['Juan', 'Santos', 'Dela Cruz', '', 'Male', '1985-06-14', 'Married', 'Purok 1', 'HH-001', 'Registered', 'Tricycle Driver', 'High School Graduate'],
            ['Maria', 'Lopez', 'Dela Cruz', '', 'Female', '1988-02-03', 'Married', 'Purok 1', 'HH-001', 'Registered', 'Sari-sari Store Owner', 'College Graduate'],
            ['Jose', 'Lopez', 'Dela Cruz', '', 'Male', '2008-09-21', 'Single', 'Purok 1', 'HH-001', 'Not Registered', 'Student', 'Elementary'],
            ['Liza', 'Lopez', 'Dela Cruz', '', 'Female', '2012-11-05', 'Single', 'Purok 1', 'HH-001', 'Not Registered', 'Student', 'Elementary'],
            ['Pedro', 'Ramos', 'Reyes', '', 'Male', '1979-03-30', 'Married', 'Purok 2', 'HH-002', 'Registered', 'Barangay Tanod', 'High School Graduate'],
            ['Ana', 'Villanueva', 'Reyes', '', 'Female', '1982-07-17', 'Married', 'Purok 2', 'HH-002', 'Registered', 'Public School Teacher', 'College Graduate'],
            ['Mark', 'Villanueva', 'Reyes', '', 'Male', '2010-01-12', 'Single', 'Purok 2', 'HH-002', 'Not Registered', 'Student', 'Elementary'],
            ['Rosa', 'Mendoza', 'Santos', '', 'Female', '1962-12-08', 'Widowed', 'Purok 3', 'HH-003', 'Registered', 'Retired', 'College Graduate'],
            ['Carlos', 'Mendoza', 'Santos', '', 'Male', '1990-04-25', 'Single', 'Purok 3', 'HH-003', 'Registered', 'Electrician', 'Vocational'],
            ['Bea', 'Mendoza', 'Santos', '', 'Female', '1994-08-19', 'Single', 'Purok 3', 'HH-003', 'Registered', 'Nurse', 'College Graduate'],
            ['Noel', 'Mendoza', 'Santos', '', 'Male', '1997-10-02', 'Single', 'Purok 3', 'HH-003', 'Registered', 'Call Center Agent', 'College Graduate'],
            ['Andres', 'Garcia', 'Bautista', '', 'Male', '1958-05-11', 'Married', 'Purok 4', 'HH-004', 'Registered', 'Farmer', 'Elementary'],
            ['Elena', 'Cruz', 'Bautista', '', 'Female', '1960-09-27', 'Married', 'Purok 4', 'HH-004', 'Registered', 'Homemaker', 'Elementary'],
            ['Ramon', 'Flores', 'Garcia', '', 'Male', '1975-01-19', 'Married', 'Purok 5', 'HH-005', 'Registered', 'Construction Worker', 'High School Graduate'],
            ['Luz', 'Aquino', 'Garcia', '', 'Female', '1977-06-06', 'Married', 'Purok 5', 'HH-005', 'Registered', 'Barangay Health Worker', 'College Graduate'],
            ['Miguel', 'Aquino', 'Garcia', '', 'Male', '2005-03-14', 'Single', 'Purok 5', 'HH-005', 'Registered', 'Student', 'Senior High'],
            ['Teresita', 'Navarro', 'Mendoza', '', 'Female', '1968-10-13', 'Separated', 'Purok 6', 'HH-006', 'Registered', 'Dressmaker', 'High School Graduate'],
            ['Paolo', 'Navarro', 'Mendoza', '', 'Male', '2001-07-28', 'Single', 'Purok 6', 'HH-006', 'Registered', 'Delivery Rider', 'College Level'],
            ['Ricardo', 'Santos', 'Villanueva', '', 'Male', '1983-11-23', 'Married', 'Purok 2', 'HH-007', 'Registered', 'Welder', 'High School Graduate'],
            ['Carmen', 'Reyes', 'Villanueva', '', 'Female', '1986-08-09', 'Married', 'Purok 2', 'HH-007', 'Registered', 'Market Vendor', 'High School Graduate'],
            ['Sofia', 'Reyes', 'Villanueva', '', 'Female', '2014-02-15', 'Single', 'Purok 2', 'HH-007', 'Not Registered', 'Student', 'Elementary'],
            ['Gabriel', 'Torres', 'Aquino', '', 'Male', '1992-09-04', 'Single', 'Purok 4', 'HH-008', 'Registered', 'IT Technician', 'College Graduate'],
            ['Andrea', 'Lim', 'Aquino', '', 'Female', '1995-12-30', 'Single', 'Purok 4', 'HH-008', 'Registered', 'Accountant', 'College Graduate'],
            ['Fernando', 'Castillo', 'Ramos', '', 'Male', '1970-04-07', 'Married', 'Purok 1', 'HH-009', 'Registered', 'Fisherman', 'High School Graduate'],
            ['Gloria', 'Bautista', 'Ramos', '', 'Female', '1973-01-22', 'Married', 'Purok 1', 'HH-009', 'Registered', 'Homemaker', 'Elementary'],
            ['Alfredo', 'Mendoza', 'Castillo', '', 'Male', '1987-07-11', 'Single', 'Purok 5', 'HH-010', 'Registered', 'Carpenter', 'High School Graduate'],
            ['Jenny Rose', 'Castillo', 'Castillo', '', 'Female', '1991-05-16', 'Single', 'Purok 5', 'HH-010', 'Registered', 'Barangay Nutrition Scholar', 'College Graduate'],
            ['Danilo', 'Aquino', 'Flores', '', 'Male', '1980-02-28', 'Married', 'Purok 3', 'HH-011', 'Registered', 'Security Guard', 'High School Graduate'],
            ['Marilou', 'Santos', 'Flores', '', 'Female', '1984-06-03', 'Married', 'Purok 3', 'HH-011', 'Registered', 'Laundry Owner', 'High School Graduate'],
            ['Benjamin', 'Cruz', 'Navarro', '', 'Male', '1999-08-08', 'Single', 'Purok 6', 'HH-012', 'Registered', 'Student', 'College'],
        ];

        $residentStmt = $pdo->prepare('INSERT INTO residents
            (resident_code, household_id, first_name, middle_name, last_name, suffix, gender, birth_date, civil_status,
             nationality, contact_number, email, address, purok, occupation, education, voter_status, status, verified, registered_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, "Filipino", ?, ?, ?, ?, ?, ?, ?, "active", 1, ?)');
        $residentIds = [];
        foreach ($residentsSeed as $i => $r) {
            $code = 'RES-2026-' . str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT);
            $email = strtolower(str_replace(' ', '', $r[0] . '.' . $r[2])) . '@example.ph';
            $contact = '0917' . str_pad((string) (2000000 + $i * 137), 7, '0', STR_PAD_LEFT);
            $registered = date('Y-m-d H:i:s', strtotime('-' . (330 - $i * 9) . ' days'));
            $residentStmt->execute([
                $code, $householdIds[$r[8]], $r[0], $r[1], $r[2], $r[3], $r[4], $r[5], $r[6],
                $contact, $email, $households[$r[8]][1], $r[7], $r[10], $r[11], $r[9], $registered,
            ]);
            $residentIds[] = (int) $pdo->lastInsertId();
        }

        // Resident user linked to the first sample resident
        $residentUserId = null;
        if (isset($residentIds[0])) {
            $pdo->prepare('INSERT INTO users (role_id, resident_id, username, email, password_hash, first_name, last_name, phone, status, created_at)
                           VALUES (?, ?, "resident", "resident@barangay360.test", ?, "Juan", "Dela Cruz", "09172000000", "active", ?)')
                ->execute([$roleIds['resident'], $residentIds[0], password_hash('Resident@12345', PASSWORD_DEFAULT), date('Y-m-d H:i:s', strtotime('-120 days'))]);
            $residentUserId = (int) $pdo->lastInsertId();
        }

        // ---------------- Officials ----------------
        $officials = [
            ['Hon. Rodolfo M. Salazar', 'Barangay Captain', 'Overall Supervision', '2023-01-01', '2026-12-31'],
            ['Ms. Ana P. Reyes', 'Barangay Secretary', 'Records & Administration', '2023-01-01', '2026-12-31'],
            ['Mr. Miguel T. Bautista', 'Barangay Treasurer', 'Finance', '2023-01-01', '2026-12-31'],
            ['Hon. Pedro R. Reyes', 'Barangay Councilor', 'Peace and Order', '2023-01-01', '2026-12-31'],
            ['Hon. Rosa M. Santos', 'Barangay Councilor', 'Health and Sanitation', '2023-01-01', '2026-12-31'],
            ['Hon. Ramon F. Garcia', 'Barangay Councilor', 'Infrastructure', '2023-01-01', '2026-12-31'],
            ['Hon. Teresita N. Mendoza', 'Barangay Councilor', 'Education and Culture', '2023-01-01', '2026-12-31'],
            ['Hon. Ricardo S. Villanueva', 'SK Chairperson', 'Youth Affairs', '2023-01-01', '2026-12-31'],
        ];
        $officialStmt = $pdo->prepare('INSERT INTO barangay_officials (full_name, position, committee, term_start, term_end, is_active, sort_order)
                                       VALUES (?, ?, ?, ?, ?, 1, ?)');
        foreach ($officials as $i => $o) {
            $officialStmt->execute([$o[0], $o[1], $o[2], $o[3], $o[4], $i + 1]);
        }

        // ---------------- Service types ----------------
        $clearanceBody = "TO WHOM IT MAY CONCERN:\n\nThis is to certify that {{resident_name}}, {{age}} years old, {{civil_status}}, a bona fide resident of {{address}}, {{barangay}}, {{municipality}}, {{province}}, has requested a Barangay Clearance for {{purpose}}.\n\nThis clearance is issued in accordance with barangay regulations and is valid for the purpose stated above. The bearer has no pending case or derogatory record filed before this office as of the date of issuance.\n\nIssued this {{date}} at {{barangay}}, {{municipality}}, Philippines.\n\nReference No.: {{reference}}";

        $indigencyBody = "TO WHOM IT MAY CONCERN:\n\nThis is to certify that {{resident_name}}, {{age}} years old, {{civil_status}}, residing at {{address}}, {{barangay}}, {{municipality}}, {{province}}, belongs to an indigent family of this barangay.\n\nThis certification is issued upon the request of the above-named person for {{purpose}}.\n\nIssued this {{date}} at {{barangay}}, {{municipality}}, Philippines.\n\nReference No.: {{reference}}";

        $residencyBody = "TO WHOM IT MAY CONCERN:\n\nThis is to certify that {{resident_name}}, {{age}} years old, {{civil_status}}, is a bona fide resident of {{address}}, {{barangay}}, {{municipality}}, {{province}}.\n\nThis certification is issued upon the request of the above-named person for {{purpose}}.\n\nIssued this {{date}} at {{barangay}}, {{municipality}}, Philippines.\n\nReference No.: {{reference}}";

        $businessBody = "TO WHOM IT MAY CONCERN:\n\nThis is to certify that a business establishment owned and operated by {{resident_name}} of {{address}}, {{barangay}}, {{municipality}}, {{province}}, has been granted a Barangay Business Clearance.\n\nThe business is hereby cleared to operate within the jurisdiction of this barangay, subject to existing laws, ordinances and regulations. Purpose: {{purpose}}.\n\nIssued this {{date}} at {{barangay}}, {{municipality}}, Philippines.\n\nReference No.: {{reference}}";

        $goodMoralBody = "TO WHOM IT MAY CONCERN:\n\nThis is to certify that {{resident_name}}, {{age}} years old, of {{address}}, {{barangay}}, {{municipality}}, {{province}}, is a person of good moral character and reputation in this community.\n\nThis certification is issued upon the request of the above-named person for {{purpose}}.\n\nIssued this {{date}} at {{barangay}}, {{municipality}}, Philippines.\n\nReference No.: {{reference}}";

        $jobSeekerBody = "TO WHOM IT MAY CONCERN:\n\nThis is to certify that {{resident_name}}, {{age}} years old, {{civil_status}}, a resident of {{address}}, {{barangay}}, {{municipality}}, {{province}}, is a first-time job seeker.\n\nThis certification is issued pursuant to Republic Act No. 11261 (First Time Jobseekers Assistance Act) for {{purpose}}.\n\nIssued this {{date}} at {{barangay}}, {{municipality}}, Philippines.\n\nReference No.: {{reference}}";

        $services = [
            ['Barangay Clearance', 'CLEARANCE', 'General clearance certifying residency and good standing in the barangay.', 50.00, 3, 'bi-shield-check', $clearanceBody],
            ['Certificate of Indigency', 'INDIGENCY', 'Certifies that a resident belongs to an indigent family for assistance purposes.', 0.00, 2, 'bi-hand-thumbs-up', $indigencyBody],
            ['Certificate of Residency', 'RESIDENCY', 'Proof of bona fide residency in the barangay.', 50.00, 2, 'bi-house-check', $residencyBody],
            ['Business Clearance', 'BUSINESS', 'Clearance for a business establishment operating within the barangay.', 150.00, 5, 'bi-shop', $businessBody],
            ['Certificate of Good Moral Character', 'GOODMORAL', 'Certification of good moral character for employment or school purposes.', 50.00, 3, 'bi-award', $goodMoralBody],
            ['First Time Job Seeker Certificate', 'JOBSEEKER', 'Certificate for first-time job seekers under RA 11261.', 0.00, 2, 'bi-briefcase', $jobSeekerBody],
        ];
        $serviceStmt = $pdo->prepare('INSERT INTO service_types (name, code, description, fee, requires_approval, processing_days, icon, template_content)
                                      VALUES (?, ?, ?, ?, 1, ?, ?, ?)');
        $serviceIds = [];
        foreach ($services as $s) {
            $serviceStmt->execute([$s[0], $s[1], $s[2], $s[3], $s[4], $s[5], $s[6]]);
            $serviceIds[$s[1]] = (int) $pdo->lastInsertId();
        }

        // ---------------- Service requests ----------------
        $purposes = [
            'Local employment application', 'School enrollment requirement', 'Scholarship application',
            'Business permit renewal', 'Financial assistance', 'Bank account opening',
            'Government ID application', 'Travel requirement', 'Medical assistance',
        ];
        $requestPlan = [
            [0, 'CLEARANCE', 'Released', 62],
            [0, 'INDIGENCY', 'Released', 40],
            [0, 'RESIDENCY', 'Approved', 6],
            [0, 'CLEARANCE', 'Pending', 1],
            [5, 'GOODMORAL', 'Ready for Pickup', 9],
            [7, 'INDIGENCY', 'Released', 95],
            [12, 'RESIDENCY', 'Rejected', 30],
            [13, 'BUSINESS', 'Released', 120],
            [15, 'JOBSEEKER', 'Approved', 14],
            [18, 'CLEARANCE', 'Under Review', 3],
            [21, 'RESIDENCY', 'Released', 150],
            [22, 'GOODMORAL', 'For Compliance', 7],
            [25, 'INDIGENCY', 'Released', 70],
            [27, 'CLEARANCE', 'Pending', 2],
            [29, 'JOBSEEKER', 'Released', 45],
            [8, 'CLEARANCE', 'Released', 110],
            [9, 'RESIDENCY', 'Approved', 18],
            [10, 'GOODMORAL', 'Ready for Pickup', 11],
            [16, 'INDIGENCY', 'Pending', 4],
            [17, 'RESIDENCY', 'Released', 85],
            [19, 'BUSINESS', 'Under Review', 8],
            [20, 'CLEARANCE', 'Released', 135],
            [23, 'RESIDENCY', 'Approved', 22],
            [24, 'INDIGENCY', 'Rejected', 52],
            [26, 'CLEARANCE', 'Released', 67],
            [28, 'GOODMORAL', 'Pending', 5],
            [3, 'RESIDENCY', 'For Compliance', 12],
            [6, 'JOBSEEKER', 'Released', 100],
        ];
        $requestStmt = $pdo->prepare('INSERT INTO service_requests
            (reference_no, resident_id, service_type_id, purpose, status, remarks, assigned_to, approved_by,
             submitted_at, processed_at, approved_at, released_at, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $historyStmt = $pdo->prepare('INSERT INTO request_status_history (request_id, status, remarks, changed_by, created_at)
                                      VALUES (?, ?, ?, ?, ?)');
        $certStmt = $pdo->prepare('INSERT INTO certificates (request_id, certificate_no, issued_date, issued_by, content)
                                   VALUES (?, ?, ?, ?, ?)');
        $certCounter = 0;

        foreach ($requestPlan as $i => $plan) {
            [$residentIdx, $serviceCode, $status, $daysAgo] = $plan;
            $submitted = date('Y-m-d H:i:s', strtotime("-{$daysAgo} days"));
            $processed = in_array($status, ['Pending'], true) ? null : date('Y-m-d H:i:s', strtotime("-{$daysAgo} days +6 hours"));
            $approved = in_array($status, ['Approved', 'Ready for Pickup', 'Released'], true)
                ? date('Y-m-d H:i:s', strtotime("-{$daysAgo} days +1 day")) : null;
            $released = $status === 'Released' ? date('Y-m-d H:i:s', strtotime("-{$daysAgo} days +2 days")) : null;
            $remarks = match ($status) {
                'Rejected' => 'Request rejected: incomplete or inconsistent information provided.',
                'For Compliance' => 'Please submit a valid proof of residency at the barangay hall.',
                'Released' => 'Certificate released to the resident.',
                'Ready for Pickup' => 'Certificate is ready for pickup at the barangay hall.',
                'Approved' => 'Request approved and awaiting certificate preparation.',
                default => null,
            };
            $reference = 'REQ-' . date('Ymd', strtotime($submitted)) . '-' . strtoupper(substr(md5((string) $i), 0, 6));
            $requestStmt->execute([
                $reference, $residentIds[$residentIdx], $serviceIds[$serviceCode],
                $purposes[$i % count($purposes)], $status, $remarks,
                in_array($status, ['Pending'], true) ? null : $staffId,
                $approved ? $captainId : null,
                $submitted, $processed, $approved, $released, $submitted,
            ]);
            $requestId = (int) $pdo->lastInsertId();

            $historyStmt->execute([$requestId, 'Pending', 'Request submitted by resident.', $residentUserId, $submitted]);
            if ($status !== 'Pending') {
                $historyStmt->execute([$requestId, $status, $remarks, $staffId, $processed ?? $submitted]);
            }

            if (in_array($status, ['Approved', 'Ready for Pickup', 'Released'], true)) {
                $certCounter++;
                $certNo = 'CERT-' . date('Y') . '-' . str_pad((string) $certCounter, 5, '0', STR_PAD_LEFT);
                $certStmt->execute([
                    $requestId, $certNo, date('Y-m-d', strtotime($approved ?? $submitted)),
                    $captainId, 'Generated certificate for ' . $reference,
                ]);
            }
        }

        // ---------------- Complaints ----------------
        $complaints = [
            [1, 'Broken streetlight along Mabini Street', 'Infrastructure', 'The streetlight near our house has been out for two weeks. It is very dark at night and poses a safety risk.', 'Resolved', 'Maintenance team replaced the bulb and checked the wiring.', 12],
            [10, 'Stray dogs near the elementary school', 'Public Safety', 'Several stray dogs are roaming near the school entrance every morning. We request assistance from the barangay.', 'In Progress', 'Coordinated with the city veterinary office for a catch-and-neuter activity.', 5],
            [16, 'Uncollected garbage in Purok 6', 'Sanitation', 'Garbage has not been collected for three days in our purok. Please schedule a collection.', 'Pending', null, 2],
        ];
        $complaintStmt = $pdo->prepare('INSERT INTO complaints (reference_no, resident_id, subject, category, description, status, remarks, handled_by, resolved_at, created_at)
                                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($complaints as $i => $c) {
            $complaintStmt->execute([
                'CMP-' . date('Ymd') . '-' . str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT),
                $residentIds[$c[0]], $c[1], $c[2], $c[3], $c[4], $c[5],
                $c[5] === 'Pending' ? null : $staffId,
                $c[6] ? date('Y-m-d H:i:s', strtotime('-' . $c[6] . ' days')) : null,
                date('Y-m-d H:i:s', strtotime('-' . ($c[6] + 14) . ' days')),
            ]);
        }

        // ---------------- Programs ----------------
        $programs = [
            ['Barangay Health and Wellness Fair', 'Free medical check-up, dental services, and health education for all residents.', 'Health', -20, 25, 85000, 'Barangay Health Center', 250, 'Hon. Rosa M. Santos', 'Ongoing'],
            ['Feeding Program 2026', 'Supplementary feeding program for undernourished children aged 2 to 5 years old.', 'Nutrition', -90, -10, 120000, 'Barangay Day Care Center', 80, 'Ms. Jenny Rose Castillo', 'Completed'],
            ['Barangay Clean-Up Drive', 'Community-wide coastal and street clean-up in partnership with volunteer groups.', 'Environment', -55, -55, 25000, 'Barangay-wide', 180, 'Hon. Ramon F. Garcia', 'Completed'],
            ['Skills Training for Out-of-School Youth', 'Vocational skills training on welding, baking, and basic computer literacy.', 'Livelihood', 15, 75, 150000, 'Barangay Multi-Purpose Hall', 60, 'Hon. Ricardo S. Villanueva', 'Planned'],
            ['Barangay Drainage Improvement Project', 'Rehabilitation of main drainage canals to prevent flooding during the rainy season.', 'Infrastructure', -35, 60, 450000, 'Purok 2 and Purok 5', 420, 'Hon. Ramon F. Garcia', 'Ongoing'],
            ['Christmas Gift-Giving and Community Program', 'Distribution of gift packs and a community celebration for children and senior citizens.', 'Community', -160, -150, 95000, 'Barangay Covered Court', 300, 'Hon. Rodolfo M. Salazar', 'Completed'],
        ];
        $programStmt = $pdo->prepare('INSERT INTO programs (title, description, category, start_date, end_date, budget, location, target_beneficiaries, responsible_official, status, created_by)
                                      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $beneficiaryStmt = $pdo->prepare('INSERT INTO beneficiaries (program_id, resident_id, name, notes) VALUES (?, ?, ?, ?)');
        $programIds = [];
        foreach ($programs as $i => $p) {
            $programStmt->execute([
                $p[0], $p[1], $p[2], date('Y-m-d', strtotime(($p[3] >= 0 ? '+' : '') . $p[3] . ' days')),
                date('Y-m-d', strtotime(($p[4] >= 0 ? '+' : '') . $p[4] . ' days')),
                $p[5], $p[6], $p[7], $p[8], $p[9], $adminId,
            ]);
            $programIds[] = (int) $pdo->lastInsertId();
        }
        $beneficiaryAssignments = [
            0 => [0, 2, 3, 6, 12, 13, 20, 23],
            1 => [2, 3, 6, 20],
            3 => [15, 17, 29, 9],
            4 => [4, 5, 16, 18, 19],
            5 => [0, 1, 7, 11, 24, 25],
        ];
        foreach ($beneficiaryAssignments as $programIdx => $residentIdxList) {
            foreach ($residentIdxList as $ri) {
                $beneficiaryStmt->execute([
                    $programIds[$programIdx], $residentIds[$ri],
                    $residentsSeed[$ri][0] . ' ' . $residentsSeed[$ri][2], 'Registered beneficiary',
                ]);
            }
        }

        // ---------------- Announcements ----------------
        $announcements = [
            ['Barangay Assembly 2026', "All residents are invited to the quarterly barangay assembly on the last Saturday of this month at 9:00 AM in the Barangay Multi-Purpose Hall.\n\nAgenda:\n1. Report on barangay projects and finances\n2. Peace and order updates\n3. Health and sanitation programs\n4. Open forum\n\nYour participation is highly encouraged.", 'Assembly', 1, -2],
            ['Free Anti-Rabies Vaccination for Pets', "The Barangay Health Office, in coordination with the City Veterinary Office, will conduct a free anti-rabies vaccination for dogs and cats.\n\nDate: Every Saturday, 8:00 AM to 12:00 NN\nVenue: Barangay Hall grounds\n\nPlease bring your pets on a leash or in a carrier.", 'Health', 1, -5],
            ['Scheduled Power Interruption Advisory', "Please be informed that there will be a scheduled power interruption affecting Purok 2, 3, and 5 this coming Sunday from 6:00 AM to 10:00 AM to facilitate line maintenance.\n\nWe apologize for the inconvenience.", 'Advisory', 1, -1],
            ['Barangay Clean-Up Drive Volunteers Needed', "We are looking for volunteers for our monthly clean-up drive this Saturday at 6:00 AM. Registration starts at the Barangay Hall.\n\nLet us work together for a cleaner and safer barangay.", 'Community', 1, -9],
            ["Senior Citizens' Monthly Check-Up", "Free blood pressure monitoring and medical consultation for senior citizens will be held at the Barangay Health Center every Wednesday, 8:00 AM to 11:00 AM.", 'Health', 1, -14],
            ['Youth Sports League Registration', "Registration for the upcoming barangay youth sports league is now open. Open to residents aged 13 to 21. Visit the SK office for details.", 'Youth', 0, null],
        ];
        $annStmt = $pdo->prepare('INSERT INTO announcements (title, content, category, is_published, published_at, created_by, created_at)
                                  VALUES (?, ?, ?, ?, ?, ?, ?)');
        foreach ($announcements as $a) {
            $createdAt = date('Y-m-d H:i:s', strtotime($a[4] . ' days'));
            $annStmt->execute([$a[0], $a[1], $a[2], $a[3], $a[3] ? $createdAt : null, $staffId, $createdAt]);
        }

        // ---------------- Documents ----------------
        $categories = [
            'Administrative Records' => 'Official barangay administrative documents',
            'Resident Records' => 'Resident and household records',
            'Resolutions' => 'Barangay council resolutions',
            'Ordinances' => 'Enacted barangay ordinances',
            'Financial Records' => 'Budgets, disbursements and financial reports',
            'Certificates' => 'Issued certificates and clearances',
            'Other Documents' => 'Other official barangay documents',
        ];
        $catStmt = $pdo->prepare('INSERT INTO document_categories (name, description) VALUES (?, ?) ON DUPLICATE KEY UPDATE description = VALUES(description)');
        $categoryIds = [];
        foreach ($categories as $name => $desc) {
            $catStmt->execute([$name, $desc]);
            $categoryIds[$name] = (int) ($pdo->lastInsertId() ?: 0);
        }
        foreach ($pdo->query('SELECT id, name FROM document_categories') as $row) {
            $categoryIds[$row['name']] = (int) $row['id'];
        }

        $uploadBase = dirname(__DIR__) . '/uploads/documents';
        if (!is_dir($uploadBase)) {
            @mkdir($uploadBase, 0775, true);
        }
        $documents = [
            ['Minutes of the Regular Barangay Council Session', 'Administrative Records', 'BR-DOC-2026-001', -18, 'MINUTES', "BARANGAY SAN ISIDRO\nMinutes of the Regular Session of the Barangay Council\n\nThis is a demonstration document generated for the Barangay360 sample dataset.\n\nResolutions discussed:\n- Approval of the barangay annual budget\n- Peace and order updates\n- Health and sanitation programs\n"],
            ['Barangay Ordinance No. 05-2026 - Curfew Hours', 'Ordinances', 'BR-ORD-2026-005', -45, 'ORDINANCE', "BARANGAY ORDINANCE NO. 05-2026\nAN ORDINANCE IMPOSING CURFEW HOURS FOR MINORS\n\nThis is a demonstration document generated for the Barangay360 sample dataset.\n\nSection 1. Curfew hours for minors shall be from 10:00 PM to 5:00 AM.\nSection 2. Exceptions apply for emergencies and school-related activities.\n"],
            ['2026 Annual Barangay Budget Report', 'Financial Records', 'BR-FIN-2026-002', -30, 'BUDGET', "2026 ANNUAL BARANGAY BUDGET REPORT\n\nThis is a demonstration document generated for the Barangay360 sample dataset.\n\nTotal Appropriations: PHP 4,850,000.00\nPersonnel Services: PHP 1,900,000.00\nMaintenance and Other Operating Expenses: PHP 1,450,000.00\nCapital Outlay: PHP 1,500,000.00\n"],
        ];
        $docStmt = $pdo->prepare('INSERT INTO barangay_documents
            (category_id, title, description, reference_no, document_date, file_name, file_path, file_type, file_size, uploaded_by, status, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, "text/plain", ?, ?, "active", ?)');
        foreach ($documents as $d) {
            $stored = 'sample-' . strtolower($d[4]) . '-' . date('Ymd') . '.txt';
            $content = $d[5];
            @file_put_contents($uploadBase . '/' . $stored, $content);
            $docStmt->execute([
                $categoryIds[$d[1]], $d[0], 'Demonstration document for the Barangay360 sample dataset.',
                $d[2], date('Y-m-d', strtotime($d[3] . ' days')),
                $d[4] . '.txt', 'uploads/documents/' . $stored, strlen($content), $staffId,
                date('Y-m-d H:i:s', strtotime($d[3] . ' days')),
            ]);
        }

        // ---------------- Notifications for the demo resident ----------------
        if ($residentUserId) {
            $notificationStmt = $pdo->prepare('INSERT INTO notifications (user_id, title, message, link, is_read, created_at) VALUES (?, ?, ?, ?, ?, ?)');
            $notificationStmt->execute([$residentUserId, 'Request approved', 'Your Certificate of Residency request has been approved and is being prepared.', 'resident/requests.php', 0, date('Y-m-d H:i:s', strtotime('-6 days'))]);
            $notificationStmt->execute([$residentUserId, 'Certificate ready for pickup', 'Your Barangay Clearance is ready for pickup at the barangay hall.', 'resident/requests.php', 0, date('Y-m-d H:i:s', strtotime('-3 days'))]);
            $notificationStmt->execute([$residentUserId, 'New announcement', 'Barangay Assembly 2026 will be held this month. Please see the announcements page.', 'resident/announcements.php', 1, date('Y-m-d H:i:s', strtotime('-2 days'))]);
        }

        // ---------------- Feedback & activity logs ----------------
        $pdo->prepare('INSERT INTO feedback (resident_id, request_id, rating, comments) VALUES (?, ?, 5, ?)')
            ->execute([$residentIds[0], 1, 'Fast and courteous service. Thank you!']);
        $pdo->prepare('INSERT INTO feedback (resident_id, request_id, rating, comments) VALUES (?, ?, 4, ?)')
            ->execute([$residentIds[7], 6, 'Processing took a little time but staff were helpful.']);

        $logStmt = $pdo->prepare('INSERT INTO activity_logs (user_id, action, entity_type, entity_id, description, ip_address, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $logStmt->execute([$adminId, 'install', 'system', null, 'Installed Barangay360 and created demonstration data.', '127.0.0.1', date('Y-m-d H:i:s')]);
        $logStmt->execute([$staffId, 'login', 'user', $staffId, 'Signed in to the system', '127.0.0.1', date('Y-m-d H:i:s', strtotime('-3 hours'))]);
        $logStmt->execute([$staffId, 'request.update', 'request', 1, 'Updated request REQ to status Released.', '127.0.0.1', date('Y-m-d H:i:s', strtotime('-2 hours'))]);

        $log[] = 'Demonstration data seeded: 30 residents, 12 households, 28 requests, 6 programs, 6 announcements.';
    } else {
        $log[] = 'Existing user accounts found - demonstration data was not re-seeded.';
    }

    $log[] = 'Installation completed successfully.';
} catch (Throwable $ex) {
    $error = $ex->getMessage();
    error_log('[Barangay360 installer] ' . $error);
}

// ------------------------------------------------------------------
// Output
// ------------------------------------------------------------------
if ($isCli) {
    echo "Barangay360 installer\n=====================\n";
    foreach ($log as $line) {
        echo ' - ' . $line . "\n";
    }
    if ($error) {
        echo "\nERROR: {$error}\n";
        exit(1);
    }
    echo "\nOpen: http://localhost/barangay360/\n";
    exit(0);
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Install Barangay360</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<style>
    *{box-sizing:border-box}
    body{margin:0;min-height:100vh;font-family:'Segoe UI',system-ui,-apple-system,sans-serif;background:#f4f6fa;color:#1d2b3a;display:flex;align-items:center;justify-content:center;padding:32px 18px}
    .wrap{max-width:680px;width:100%}
    .brand{display:flex;align-items:center;gap:12px;margin-bottom:22px}
    .mark{width:46px;height:46px;border-radius:12px;background:#14406b;color:#fff;display:flex;align-items:center;justify-content:center;font-size:22px}
    .brand strong{font-size:20px;color:#0b1f33;display:block}
    .brand span{font-size:13px;color:#6b7c93}
    .card{background:#fff;border:1px solid #e3e9f2;border-radius:18px;box-shadow:0 18px 50px rgba(16,42,68,.08);padding:34px}
    h1{margin:0 0 6px;font-size:25px;color:#0b1f33}
    .sub{color:#6b7c93;margin:0 0 24px;font-size:14px}
    .log{list-style:none;padding:0;margin:0 0 24px}
    .log li{display:flex;gap:10px;padding:9px 0;border-bottom:1px solid #eef2f7;font-size:14px;color:#42546b}
    .log li:last-child{border-bottom:0}
    .log i{color:#188a5a}
    .error{background:#fdecec;border:1px solid #f6c9c9;color:#a52020;padding:14px 16px;border-radius:10px;font-size:14px;margin-bottom:20px;word-break:break-word}
    .creds{background:#f6f9fd;border:1px solid #e3e9f2;border-radius:12px;padding:18px;margin:0 0 22px}
    .creds h3{margin:0 0 12px;font-size:14px;text-transform:uppercase;letter-spacing:.06em;color:#6b7c93}
    table{width:100%;border-collapse:collapse;font-size:14px}
    td{padding:6px 0;color:#42546b}
    td:first-child{font-weight:600;color:#1d2b3a;width:45%}
    code{background:#e9f0f9;padding:2px 7px;border-radius:5px;font-size:13px;color:#14406b}
    .actions{display:flex;gap:10px;flex-wrap:wrap}
    .btn{display:inline-flex;align-items:center;gap:8px;background:#14406b;color:#fff;text-decoration:none;padding:12px 20px;border-radius:10px;font-weight:600;font-size:14px;border:0;cursor:pointer}
    .btn.secondary{background:#eef3f9;color:#14406b}
    .note{font-size:12.5px;color:#8a97a8;line-height:1.6;margin-top:20px}
    .warning{background:#fff8e8;border:1px solid #f3e2b6;color:#8a6400;padding:12px 14px;border-radius:10px;font-size:13px;margin-top:18px}
</style>
</head>
<body>
<div class="wrap">
    <div class="brand">
        <div class="mark"><i class="bi bi-buildings"></i></div>
        <div><strong>Barangay360</strong><span>Barangay Information System</span></div>
    </div>
    <div class="card">
        <h1><?= $error ? 'Installation problem' : 'Installation complete' ?></h1>
        <p class="sub"><?= $error ? 'The installer encountered an error.' : 'Barangay360 is ready to use.' ?></p>

        <?php if ($error): ?>
            <div class="error"><?= htmlspecialchars($error) ?></div>
            <div class="actions">
                <a class="btn" href="install.php">Try again</a>
                <a class="btn secondary" href="../index.php">Go to homepage</a>
            </div>
            <p class="note">Make sure MySQL is running in XAMPP and the credentials in <code>config/database.php</code> are correct.</p>
        <?php else: ?>
            <ul class="log">
                <?php foreach ($log as $line): ?>
                    <li><i class="bi bi-check-circle-fill"></i><span><?= htmlspecialchars($line) ?></span></li>
                <?php endforeach; ?>
            </ul>

            <?php if ($seeded): ?>
                <div class="creds">
                    <h3>Demo accounts</h3>
                    <table>
                        <tr><td>Administrator</td><td><code>admin@barangay360.test</code> / <code>Admin@12345</code></td></tr>
                        <tr><td>Barangay Staff</td><td><code>staff@barangay360.test</code> / <code>Staff@12345</code></td></tr>
                        <tr><td>Barangay Captain</td><td><code>captain@barangay360.test</code> / <code>Captain@12345</code></td></tr>
                        <tr><td>Resident</td><td><code>resident@barangay360.test</code> / <code>Resident@12345</code></td></tr>
                    </table>
                </div>
                <div class="warning"><i class="bi bi-shield-exclamation"></i> These credentials are for local development only. Sign in and change the administrator password before deploying.</div>
            <?php endif; ?>

            <div class="actions" style="margin-top:22px">
                <a class="btn" href="../index.php"><i class="bi bi-house-door"></i> Open website</a>
                <a class="btn secondary" href="../auth/login.php"><i class="bi bi-box-arrow-in-right"></i> Sign in</a>
            </div>
            <p class="note">To rebuild the demo dataset later, open <code>database/install.php?reset=1</code>. This drops and recreates the application database.</p>
        <?php endif; ?>
    </div>
</div>
</body>
</html>
