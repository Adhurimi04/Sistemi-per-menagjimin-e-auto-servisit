<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
app_start_session();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}

function app_ensure_service_catalog(mysqli $connection): void
{
    $connection->query(
        "CREATE TABLE IF NOT EXISTS service_catalog (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            service_name VARCHAR(150) NOT NULL,
            default_price DECIMAL(10, 2) NOT NULL,
            UNIQUE KEY uq_service_catalog_name (service_name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $catalogCount = (int) $connection->query(
        'SELECT COUNT(*) AS total FROM service_catalog'
    )->fetch_assoc()['total'];
    if ($catalogCount === 0) {
        $catalogInsert = $connection->prepare(
            'INSERT INTO service_catalog (service_name, default_price) VALUES (?, ?)'
        );
        $catalogServices = [
            ['Ndërrimi i 4 gomave + Balancimi', '20.00'],
            ['Vetëm Balancimi i gomave (4 copë)', '10.00'],
            ['Ndërrim vaji dhe filtra (Punë dore + Vaj)', '55.00'],
            ['Ndërrim diskave dhe pllakave të frenave', '85.00'],
            ['Diagnostikë kompjuterike (OBD2)', '15.00'],
            ['Regjistrim/Gjeometri e rrotave (Optika)', '25.00'],
            ['Mbushje e klimës (Freon R134a)', '30.00'],
        ];
        foreach ($catalogServices as [$serviceName, $defaultPrice]) {
            $catalogInsert->bind_param('ss', $serviceName, $defaultPrice);
            $catalogInsert->execute();
        }
    }
}

try {
    $method = $_SERVER['REQUEST_METHOD'];
    if ($method === 'GET' && ($_GET['action'] ?? '') === 'pricing') {
        $conn = app_tasks_database();
        if (app_database_config()['create_database']) {
            app_ensure_service_catalog($conn);
        }
        $catalog = $conn->query(
            'SELECT id, service_name, default_price FROM service_catalog ORDER BY service_name'
        )->fetch_all(MYSQLI_ASSOC);
        app_json_response(['catalog' => $catalog]);
    }

    $user = app_require_user(app_database());
    $role = $user['role'];

    $conn = app_tasks_database();

    if (app_database_config()['create_database']) {
        $priceColumn = $conn->query("SHOW COLUMNS FROM service_tasks LIKE 'price'");
        if ($priceColumn->num_rows === 0) {
            $conn->query(
                'ALTER TABLE service_tasks
                 ADD COLUMN price DECIMAL(10, 2) NOT NULL DEFAULT 0.00 AFTER status'
            );
        }
        $plateColumn = $conn->query("SHOW COLUMNS FROM service_tasks LIKE 'vehicle_plate'");
        if ($plateColumn->num_rows === 0) {
            $conn->query(
                'ALTER TABLE service_tasks
                 ADD COLUMN vehicle_plate VARCHAR(30) NULL AFTER vehicle_id'
            );
        }
        $vehicleDescriptionColumn = $conn->query("SHOW COLUMNS FROM service_tasks LIKE 'vehicle_description'");
        if ($vehicleDescriptionColumn->num_rows === 0) {
            $conn->query(
                'ALTER TABLE service_tasks
                 ADD COLUMN vehicle_description VARCHAR(160) NOT NULL DEFAULT \'\' AFTER vehicle_plate'
            );
        }
        $customerColumn = $conn->query("SHOW COLUMNS FROM service_tasks LIKE 'customer_user_id'");
        if ($customerColumn->num_rows === 0) {
            $conn->query(
                'ALTER TABLE service_tasks
                 ADD COLUMN customer_user_id BIGINT UNSIGNED NULL AFTER vehicle_description'
            );
        }
        $bookingColumn = $conn->query("SHOW COLUMNS FROM service_tasks LIKE 'booking_id'");
        if ($bookingColumn->num_rows === 0) {
            $conn->query(
                'ALTER TABLE service_tasks
                 ADD COLUMN booking_id BIGINT UNSIGNED NULL AFTER customer_user_id'
            );
        }
        $customerIndex = $conn->query("SHOW INDEX FROM service_tasks WHERE Key_name = 'idx_service_tasks_customer'");
        if ($customerIndex->num_rows === 0) {
            $conn->query('ALTER TABLE service_tasks ADD INDEX idx_service_tasks_customer (customer_user_id)');
        }
        $bookingIndex = $conn->query("SHOW INDEX FROM service_tasks WHERE Key_name = 'uq_service_tasks_booking'");
        if ($bookingIndex->num_rows === 0) {
            $conn->query('ALTER TABLE service_tasks ADD UNIQUE KEY uq_service_tasks_booking (booking_id)');
        }

        app_ensure_service_catalog($conn);
    }

    if ($method === 'GET') {
        $vehiclePlate = trim((string) ($user['vehicle_plate'] ?? ''));

        if ($role === 'client') {
            $statement = $conn->prepare(
                'SELECT id, vehicle_id, vehicle_plate, vehicle_description, customer_user_id,
                        booking_id, assigned_to, title, status, price, created_at
                 FROM service_tasks
                 WHERE customer_user_id = ?
                    OR (vehicle_id = ? AND ? > 0)
                    OR (vehicle_plate = ? AND ? <> \'\')
                 ORDER BY created_at DESC'
            );
            $userId = (int) $user['id'];
            $vehicleId = (int) ($user['vehicle_id'] ?? 0);
            $statement->bind_param('iiiss', $userId, $vehicleId, $vehicleId, $vehiclePlate, $vehiclePlate);
            $statement->execute();
            $result = $statement->get_result();
        } else {
            $result = $conn->query(
                'SELECT id, vehicle_id, vehicle_plate, vehicle_description, customer_user_id,
                        booking_id, assigned_to, title, status, price, created_at
                 FROM service_tasks ORDER BY created_at DESC'
            );
        }

        $tasks = [];
        while ($task = $result->fetch_assoc()) {
            $tasks[] = $task;
        }
        $catalog = $conn->query(
            'SELECT id, service_name, default_price FROM service_catalog ORDER BY service_name'
        )->fetch_all(MYSQLI_ASSOC);
        app_json_response(['success' => true, 'data' => $tasks, 'catalog' => $catalog]);
    }

    if ($method === 'POST') {
        if ($role !== 'admin') {
            app_json_response(['success' => false, 'message' => 'Vetëm administratori mund të krijojë detyra.'], 403);
        }
    } elseif ($method === 'PUT') {
        if (!in_array($role, ['admin', 'mechanic'], true)) {
            app_json_response(['success' => false, 'message' => 'Nuk keni leje për këtë veprim.'], 403);
        }
    } elseif ($method === 'DELETE') {
        if ($role !== 'admin') {
            app_json_response(['success' => false, 'message' => 'Vetëm Administratori mund të fshijë detyra.'], 403);
        }
    } else {
        app_json_response(['success' => false, 'message' => 'Metoda e kërkesës nuk lejohet.'], 405);
    }

    app_require_csrf();
    $data = app_request_data();

    if ($method === 'PUT') {
        $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
        $status = $data['status'] ?? null;
        $allowedStatuses = ['TODO', 'IN_PROGRESS', 'DONE'];
        if (!$id || $id < 1 || !is_string($status) || !in_array($status, $allowedStatuses, true)) {
            app_json_response(['success' => false, 'message' => 'ID dhe statusi i vlefshëm janë të detyrueshme.'], 400);
        }

        $currentStatus = null;
        if ($role === 'mechanic') {
            $current = $conn->prepare('SELECT status FROM service_tasks WHERE id = ?');
            $current->bind_param('i', $id);
            $current->execute();
            $currentTask = $current->get_result()->fetch_assoc();
            if (!$currentTask) {
                app_json_response(['success' => false, 'message' => 'Detyra nuk u gjet.'], 404);
            }
            $currentStatus = $currentTask['status'];

            $allowedTransitions = [
                'TODO' => ['IN_PROGRESS', 'DONE'],
                'IN_PROGRESS' => ['DONE'],
            ];
            if (!in_array($status, $allowedTransitions[$currentStatus] ?? [], true)) {
                app_json_response([
                    'success' => false,
                    'message' => 'Mekaniku mund t’i kalojë detyrat vetëm nga pritja në proces/përfundim ose nga procesi në përfundim.',
                ], 403);
            }
        }

        $update = $role === 'mechanic'
            ? $conn->prepare('UPDATE service_tasks SET status = ? WHERE id = ? AND status = ?')
            : $conn->prepare('UPDATE service_tasks SET status = ? WHERE id = ?');
        if ($role === 'mechanic') {
            $update->bind_param('sis', $status, $id, $currentStatus);
        } else {
            $update->bind_param('si', $status, $id);
        }
        $update->execute();
        if ($update->affected_rows === 0) {
            if ($role === 'mechanic') {
                app_json_response(['success' => false, 'message' => 'Statusi i detyrës ndryshoi. Rifresko listën dhe provo përsëri.'], 409);
            }
            $check = $conn->prepare('SELECT id FROM service_tasks WHERE id = ?');
            $check->bind_param('i', $id);
            $check->execute();
            $check->store_result();
            if ($check->num_rows === 0) {
                app_json_response(['success' => false, 'message' => 'Detyra nuk u gjet.'], 404);
            }
        }
        app_json_response(['success' => true, 'message' => 'Statusi u përditësua!', 'status' => $status]);
    }

    if ($method === 'DELETE') {
        $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || $id < 1) {
            app_json_response(['success' => false, 'message' => 'ID e detyrës nuk është e vlefshme.'], 400);
        }
        $delete = $conn->prepare('DELETE FROM service_tasks WHERE id = ?');
        $delete->bind_param('i', $id);
        $delete->execute();
        if ($delete->affected_rows === 0) {
            app_json_response(['success' => false, 'message' => 'Detyra nuk u gjet.'], 404);
        }
        app_json_response(['success' => true, 'message' => 'Detyra u fshi me sukses.']);
    }

    $title = trim((string) ($data['title'] ?? ''));
    $vehicleIdInput = $data['vehicle_id'] ?? null;
    $vehicleId = $vehicleIdInput === null || $vehicleIdInput === '' || $vehicleIdInput === 0 || $vehicleIdInput === '0'
        ? null
        : filter_var($vehicleIdInput, FILTER_VALIDATE_INT);
    $assignedTo = isset($data['assigned_to'])
        ? filter_var($data['assigned_to'], FILTER_VALIDATE_INT)
        : null;
    $vehiclePlateInput = $data['vehicle_plate'] ?? '';
    if (!is_string($vehiclePlateInput)) {
        app_json_response(['success' => false, 'message' => 'Targa nuk është e vlefshme.'], 400);
    }
    $vehiclePlate = strtoupper(trim($vehiclePlateInput));
    $vehicleDescriptionInput = $data['vehicle_description'] ?? '';
    if (!is_string($vehicleDescriptionInput)) {
        app_json_response(['success' => false, 'message' => 'Përshkrimi i veturës nuk është i vlefshëm.'], 400);
    }
    $vehicleDescription = trim($vehicleDescriptionInput);
    if (mb_strlen($vehicleDescription) > 160) {
        app_json_response(['success' => false, 'message' => 'Përshkrimi i veturës nuk mund të kalojë 160 karaktere.'], 400);
    }

    $customerUserInput = $data['customer_user_id'] ?? null;
    $customerUserId = $customerUserInput === null || $customerUserInput === ''
        ? null
        : filter_var($customerUserInput, FILTER_VALIDATE_INT);
    if ($customerUserInput !== null && $customerUserInput !== '' && (!$customerUserId || $customerUserId < 1)) {
        app_json_response(['success' => false, 'message' => 'Klienti i zgjedhur nuk është i vlefshëm.'], 400);
    }

    $bookingInput = $data['booking_id'] ?? null;
    $bookingId = $bookingInput === null || $bookingInput === ''
        ? null
        : filter_var($bookingInput, FILTER_VALIDATE_INT);
    if ($bookingInput !== null && $bookingInput !== '' && (!$bookingId || $bookingId < 1)) {
        app_json_response(['success' => false, 'message' => 'Rezervimi i zgjedhur nuk është i vlefshëm.'], 400);
    }

    $bookingStatus = null;
    if ($bookingId !== null) {
        $bookingQuery = app_database()->prepare(
            'SELECT b.id, b.user_id, b.vehicle, b.status
             FROM bookings b WHERE b.id = ?'
        );
        $bookingQuery->execute([$bookingId]);
        $booking = $bookingQuery->fetch();
        if (!$booking) {
            app_json_response(['success' => false, 'message' => 'Rezervimi nuk u gjet.'], 404);
        }
        if ($booking['status'] === 'cancelled') {
            app_json_response(['success' => false, 'message' => 'Nuk mund të krijohet punë për një rezervim të anuluar.'], 409);
        }
        if ($customerUserId !== null && $customerUserId !== (int) $booking['user_id']) {
            app_json_response(['success' => false, 'message' => 'Klienti nuk përputhet me rezervimin.'], 422);
        }
        $customerUserId = (int) $booking['user_id'];
        $bookingStatus = $booking['status'];
        if ($vehicleDescription === '') {
            $vehicleDescription = trim((string) $booking['vehicle']);
        }

        $existingBookingTask = $conn->prepare('SELECT id FROM service_tasks WHERE booking_id = ? LIMIT 1');
        $existingBookingTask->bind_param('i', $bookingId);
        $existingBookingTask->execute();
        $existingTask = $existingBookingTask->get_result()->fetch_assoc();
        if ($existingTask) {
            app_json_response([
                'success' => false,
                'message' => 'Për këtë rezervim ekziston tashmë puna e servisit #' . $existingTask['id'] . '.',
            ], 409);
        }
    }

    if ($customerUserId !== null) {
        $customerQuery = app_database()->prepare(
            'SELECT id, role, vehicle_id, vehicle_plate, is_active FROM users WHERE id = ?'
        );
        $customerQuery->execute([$customerUserId]);
        $customer = $customerQuery->fetch();
        if (!$customer || $customer['role'] !== 'client' || (int) $customer['is_active'] !== 1) {
            app_json_response(['success' => false, 'message' => 'Zgjedh një llogari klienti aktive.'], 422);
        }
        if ($vehicleId === null && $customer['vehicle_id'] !== null) {
            $vehicleId = (int) $customer['vehicle_id'];
        }
        if ($vehiclePlate === '' && !empty($customer['vehicle_plate'])) {
            $vehiclePlate = strtoupper(trim($customer['vehicle_plate']));
        }
    }

    $status = (string) ($data['status'] ?? ($bookingStatus === 'completed' ? 'DONE' : 'TODO'));
    $price = $data['price'] ?? '0.00';
    if (is_float($price) || is_int($price)) {
        $price = number_format((float) $price, 2, '.', '');
    }
    if ($title === '' || mb_strlen($title) > 255) {
        app_json_response(['success' => false, 'message' => 'Titulli i detyrës është i detyrueshëm.'], 400);
    }
    if ($assignedTo !== null && (!$assignedTo || $assignedTo < 1)) {
        app_json_response(['success' => false, 'message' => 'ID e mekanikut nuk është e vlefshme.'], 400);
    }
    if (strlen($vehiclePlate) > 30 || ($vehiclePlate !== '' && !preg_match('/\A[A-Z0-9 -]+\z/', $vehiclePlate))) {
        app_json_response(['success' => false, 'message' => 'Targa nuk është e vlefshme.'], 400);
    }
    if ($vehicleId !== null && (!$vehicleId || $vehicleId < 1)) {
        app_json_response(['success' => false, 'message' => 'ID e veturës nuk është e vlefshme.'], 400);
    }
    if ($vehicleId === null && $vehiclePlate === '' && $customerUserId === null) {
        app_json_response(['success' => false, 'message' => 'Zgjedh një klient ose plotëso ID-në e veturës/targën.'], 400);
    }
    $vehicleId = $vehicleId ?? 0;
    if (!in_array($status, ['TODO', 'IN_PROGRESS', 'DONE'], true)) {
        app_json_response(['success' => false, 'message' => 'Statusi nuk është i vlefshëm.'], 400);
    }
    if (!is_string($price) || !preg_match('/\A(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,2})?\z/', $price) || (float) $price <= 0) {
        app_json_response(['success' => false, 'message' => 'Çmimi duhet të jetë më i madh se 0.00 € dhe deri në dy shifra dhjetore.'], 400);
    }

    if ($assignedTo === null) {
        $insert = $conn->prepare(
            'INSERT INTO service_tasks
                (vehicle_id, vehicle_plate, vehicle_description, customer_user_id, booking_id,
                 assigned_to, title, status, price)
             VALUES (?, ?, ?, NULLIF(?, 0), NULLIF(?, 0), NULL, ?, ?, ?)'
        );
        $customerIdForInsert = $customerUserId ?? 0;
        $bookingIdForInsert = $bookingId ?? 0;
        $insert->bind_param(
            'issiisss',
            $vehicleId,
            $vehiclePlate,
            $vehicleDescription,
            $customerIdForInsert,
            $bookingIdForInsert,
            $title,
            $status,
            $price
        );
    } else {
        $insert = $conn->prepare(
            'INSERT INTO service_tasks
                (vehicle_id, vehicle_plate, vehicle_description, customer_user_id, booking_id,
                 assigned_to, title, status, price)
             VALUES (?, ?, ?, NULLIF(?, 0), NULLIF(?, 0), ?, ?, ?, ?)'
        );
        $customerIdForInsert = $customerUserId ?? 0;
        $bookingIdForInsert = $bookingId ?? 0;
        $insert->bind_param(
            'issiiisss',
            $vehicleId,
            $vehiclePlate,
            $vehicleDescription,
            $customerIdForInsert,
            $bookingIdForInsert,
            $assignedTo,
            $title,
            $status,
            $price
        );
    }
    $insert->execute();
    $newTaskId = $conn->insert_id;

    $resendApiKey = getenv('RESEND_API_KEY');
    $safeTitle = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $emailData = [
        'from' => 'onboarding@resend.dev',
        'to' => ['adhurimmehmetii2006@gmail.com'],
        'subject' => "Auto Pro - Detyrë e re Servisi #{$newTaskId}",
        'html' => "
            <h2>Përshëndetje Adhurim,</h2>
            <p>Është krijuar me sukses një detyrë e re servisi në sistemin <strong>Auto Pro</strong>:</p>
            <ul>
                <li><strong>ID e Detyrës:</strong> #{$newTaskId}</li>
                <li><strong>Titulli:</strong> {$safeTitle}</li>
                <li><strong>ID e Vetures:</strong> {$vehicleId}</li>
                <li><strong>Statusi:</strong> {$status}</li>
                <li><strong>Çmimi total:</strong> {$price} € (përfshirë TVSH-në)</li>
            </ul>
            <p>Numri i kontaktit: 045916042</p>
        ",
    ];

    $response = null;
    $curlError = null;
    $httpCode = 0;
    if ($resendApiKey) {
        $ch = curl_init('https://api.resend.com/emails');
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $resendApiKey,
            'Content-Type: application/json',
        ]);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($emailData));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        $response = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
    } else {
        $curlError = 'RESEND_API_KEY is not configured.';
    }

    $emailSent = $httpCode >= 200 && $httpCode < 300;
    http_response_code(201);
    echo json_encode([
        'success' => true,
        'message' => $emailSent
            ? 'Detyra u ruajt me sukses në databazë dhe email-i u dërgua!'
            : 'Detyra u ruajt në databazë, por dërgimi i email-it dështoi.',
        'task_id' => $newTaskId,
        'price' => $price,
        'resend_http_code' => $httpCode,
        'resend_details' => (is_string($response) ? json_decode($response) : null) ?? $curlError,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $error) {
    app_api_error($error);
}
