<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
app_start_session();

try {
    $db = app_database();
    $user = app_require_user($db);
    app_require_admin($user);

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $users = $db->query(
            "SELECT id, name, email, phone, role, vehicle_id, vehicle_plate, is_active, created_at
             FROM users
             ORDER BY created_at DESC"
        )->fetchAll();
        app_json_response(['users' => $users]);
    }

    if (!in_array($_SERVER['REQUEST_METHOD'], ['POST', 'PATCH'], true)) {
        app_json_response(['error' => 'Metoda nuk lejohet.'], 405);
    }
    app_require_csrf();
    $data = app_request_data();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        foreach (['name', 'email', 'phone', 'password', 'role', 'vehicle_plate'] as $field) {
            if (isset($data[$field]) && !is_string($data[$field])) {
                app_json_response(['error' => 'Të dhënat e llogarisë nuk janë të vlefshme.'], 422);
            }
        }
        $name = trim($data['name'] ?? '');
        $email = strtolower(trim($data['email'] ?? ''));
        $phone = trim($data['phone'] ?? '');
        $password = $data['password'] ?? '';
        $role = $data['role'] ?? '';
        $plate = strtoupper(trim($data['vehicle_plate'] ?? ''));

        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            app_json_response(['error' => 'Emri duhet të ketë 2 deri në 120 karaktere.'], 422);
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            app_json_response(['error' => 'Shkruaj një adresë emaili të vlefshme.'], 422);
        }
        if (mb_strlen($phone) > 40) {
            app_json_response(['error' => 'Numri i telefonit nuk mund të kalojë 40 karaktere.'], 422);
        }
        if (strlen($password) < 10 || strlen($password) > 72) {
            app_json_response(['error' => 'Fjalëkalimi duhet të ketë 10 deri në 72 karaktere.'], 422);
        }
        if (!in_array($role, ['client', 'mechanic'], true)) {
            app_json_response(['error' => 'Mund të krijosh vetëm llogari klienti ose mekaniku.'], 422);
        }
        if (strlen($plate) > 30 || ($plate !== '' && !preg_match('/\A[A-Z0-9 -]+\z/', $plate))) {
            app_json_response(['error' => 'Targa mund të përmbajë vetëm shkronja, numra, hapësira dhe viza.'], 422);
        }
        if ($role !== 'client' && $plate !== '') {
            app_json_response(['error' => 'Targa mund t’i caktohet vetëm një klienti.'], 422);
        }
        if ($plate !== '') {
            $plateCheck = $db->prepare('SELECT id FROM users WHERE vehicle_plate = ? LIMIT 1');
            $plateCheck->execute([$plate]);
            if ($plateCheck->fetch()) {
                app_json_response(['error' => 'Kjo targë është caktuar tashmë te një llogari.'], 409);
            }
        }

        try {
            $statement = $db->prepare(
                'INSERT INTO users (name, email, phone, password_hash, role, vehicle_plate)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $statement->execute([
                $name,
                $email,
                $phone,
                password_hash($password, PASSWORD_DEFAULT),
                $role,
                $plate === '' ? null : $plate,
            ]);
        } catch (PDOException $error) {
            if ($error->getCode() === '23000') {
                $emailCheck = $db->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
                $emailCheck->execute([$email]);
                app_json_response([
                    'error' => $emailCheck->fetch()
                        ? 'Emaili është regjistruar tashmë.'
                        : 'Kjo targë është caktuar tashmë te një llogari.',
                ], 409);
            }
            throw $error;
        }
        app_json_response(['message' => 'Llogaria u krijua me sukses.'], 201);
    }

    $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
    if (!$id) {
        app_json_response(['error' => 'Përdoruesi nuk është i vlefshëm.'], 422);
    }

    $targetQuery = $db->prepare('SELECT id, role, vehicle_plate, is_active FROM users WHERE id = ?');
    $targetQuery->execute([$id]);
    $target = $targetQuery->fetch();
    if (!$target) {
        app_json_response(['error' => 'Përdoruesi nuk u gjet.'], 404);
    }

    $updates = [];
    $parameters = [];
    $nextRole = $target['role'];
    $nextActive = (int) $target['is_active'];
    if (array_key_exists('role', $data)) {
        $role = $data['role'];
        if (!is_string($role) || !in_array($role, ['admin', 'client', 'mechanic'], true)) {
            app_json_response(['error' => 'Roli nuk është i vlefshëm.'], 422);
        }
        $updates[] = 'role = ?';
        $parameters[] = $role;
        $nextRole = $role;
        if (
            $role !== 'client'
            && !array_key_exists('vehicle_plate', $data)
            && !empty($target['vehicle_plate'])
        ) {
            $updates[] = 'vehicle_plate = NULL';
        }
    }

    if (array_key_exists('vehicle_id', $data)) {
        $vehicleId = $data['vehicle_id'] === null || $data['vehicle_id'] === ''
            ? null
            : filter_var($data['vehicle_id'], FILTER_VALIDATE_INT);
        if ($vehicleId !== null && (!$vehicleId || $vehicleId < 1)) {
            app_json_response(['error' => 'ID e veturës nuk është e vlefshme.'], 422);
        }
        $updates[] = 'vehicle_id = ?';
        $parameters[] = $vehicleId;
    }

    if (array_key_exists('vehicle_plate', $data)) {
        if ($data['vehicle_plate'] !== null && !is_string($data['vehicle_plate'])) {
            app_json_response(['error' => 'Targa nuk është e vlefshme.'], 422);
        }
        $plate = strtoupper(trim($data['vehicle_plate'] ?? ''));
        if (strlen($plate) > 30 || ($plate !== '' && !preg_match('/\A[A-Z0-9 -]+\z/', $plate))) {
            app_json_response(['error' => 'Targa mund të përmbajë vetëm shkronja, numra, hapësira dhe viza.'], 422);
        }
        if ($nextRole !== 'client' && $plate !== '') {
            app_json_response(['error' => 'Targa mund t’i caktohet vetëm një klienti.'], 422);
        }
        if ($plate !== '') {
            $plateCheck = $db->prepare('SELECT id FROM users WHERE vehicle_plate = ? AND id <> ? LIMIT 1');
            $plateCheck->execute([$plate, $id]);
            if ($plateCheck->fetch()) {
                app_json_response(['error' => 'Kjo targë është caktuar tashmë te një llogari.'], 409);
            }
        }
        $updates[] = 'vehicle_plate = ?';
        $parameters[] = $plate === '' ? null : $plate;
    }

    if (array_key_exists('is_active', $data)) {
        if (!in_array($data['is_active'], [true, false, 0, 1, '0', '1'], true)) {
            app_json_response(['error' => 'Statusi i llogarisë nuk është i vlefshëm.'], 422);
        }
        $nextActive = (int) $data['is_active'];
        if ((int) $user['id'] === $id && $nextActive !== 1) {
            app_json_response(['error' => 'Nuk mund ta çaktivizosh llogarinë tënde aktive.'], 409);
        }
        $updates[] = 'is_active = ?';
        $parameters[] = $nextActive;
    }

    if (!$updates) {
        app_json_response(['error' => 'Nuk ka të dhëna për përditësim.'], 422);
    }

    if (
        $target['role'] === 'admin'
        && (int) $target['is_active'] === 1
        && ($nextRole !== 'admin' || $nextActive !== 1)
    ) {
        $admins = (int) $db->query(
            "SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1"
        )->fetchColumn();
        if ($admins <= 1) {
            app_json_response(['error' => 'Sistemi duhet të ketë së paku një administrator aktiv.'], 409);
        }
    }

    $parameters[] = $id;
    $statement = $db->prepare('UPDATE users SET ' . implode(', ', $updates) . ' WHERE id = ?');
    $statement->execute($parameters);
    if ($statement->rowCount() === 0) {
        $check = $db->prepare('SELECT id FROM users WHERE id = ?');
        $check->execute([$id]);
        if (!$check->fetch()) {
            app_json_response(['error' => 'Klienti nuk u gjet.'], 404);
        }
    }
    app_json_response(['message' => 'Përdoruesi u përditësua.']);
} catch (Throwable $error) {
    app_api_error($error);
}
