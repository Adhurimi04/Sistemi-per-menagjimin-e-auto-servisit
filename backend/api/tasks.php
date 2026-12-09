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

function app_tasks_error(string $message, int $status): void
{
    app_json_response(['success' => false, 'message' => $message], $status);
}

function app_tasks_id($value, string $label): ?int
{
    if ($value === null || $value === '') {
        return null;
    }

    $id = filter_var($value, FILTER_VALIDATE_INT);
    if ($id === false || $id < 1) {
        app_tasks_error($label . ' nuk është e vlefshme.', 400);
    }
    return (int) $id;
}

function app_tasks_decimal($value, string $label, bool $allowZero = true): string
{
    if (is_float($value) || is_int($value)) {
        $value = number_format((float) $value, 2, '.', '');
    }
    if (!is_string($value)
        || !preg_match('/\A(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,2})?\z/', $value)
        || (!$allowZero && (float) $value <= 0)) {
        app_tasks_error($label . ' duhet të jetë një shumë e vlefshme deri në dy shifra dhjetore.', 400);
    }
    return number_format((float) $value, 2, '.', '');
}

function app_tasks_mechanic(PDO $db, ?int $mechanicId): ?int
{
    if ($mechanicId === null) {
        return null;
    }

    $statement = $db->prepare(
        "SELECT id FROM users
         WHERE id = ? AND role = 'mechanic' AND is_active = 1"
    );
    $statement->execute([$mechanicId]);
    if (!$statement->fetchColumn()) {
        app_tasks_error('Zgjedh një mekanik aktiv nga lista.', 422);
    }
    return $mechanicId;
}

function app_tasks_status_to_booking(string $status): ?string
{
    if ($status === 'IN_PROGRESS') {
        return 'in_progress';
    }
    if ($status === 'DONE') {
        return 'completed';
    }
    return null;
}

function app_tasks_sync_booking(PDO $db, int $bookingId, array $fields): void
{
    $booking = $db->prepare(
        'SELECT status, mechanic_id, mechanic_notes, replaced_parts, final_cost
         FROM bookings WHERE id = ? FOR UPDATE'
    );
    $booking->execute([$bookingId]);
    $current = $booking->fetch();
    if (!$current) {
        app_tasks_error('Rezervimi i lidhur nuk u gjet.', 409);
    }
    if ($current['status'] === 'cancelled') {
        app_tasks_error('Puna e lidhur me një rezervim të anuluar nuk mund të ndryshohet.', 409);
    }

    $db->prepare(
        'UPDATE bookings
         SET mechanic_id = ?, mechanic_notes = ?, replaced_parts = ?, final_cost = ?
         WHERE id = ?'
    )->execute([
        !empty($fields['mechanic_changed']) ? $fields['mechanic_id'] : $current['mechanic_id'],
        $fields['mechanic_notes'] ?? $current['mechanic_notes'],
        $fields['replaced_parts'] ?? $current['replaced_parts'],
        $fields['final_cost'] ?? $current['final_cost'],
        $bookingId,
    ]);

    if ($fields['booking_status'] !== null) {
        $db->prepare('UPDATE bookings SET status = ? WHERE id = ?')
            ->execute([$fields['booking_status'], $bookingId]);
    }
}

try {
    $method = $_SERVER['REQUEST_METHOD'];
    $db = app_database();

    if ($method === 'GET' && ($_GET['action'] ?? '') === 'pricing') {
        $catalogStatement = $db->prepare(
            'SELECT id, service_name, default_price
             FROM service_catalog ORDER BY service_name'
        );
        $catalogStatement->execute();
        $catalog = $catalogStatement->fetchAll();
        app_json_response(['success' => true, 'catalog' => $catalog]);
    }

    $user = app_require_user($db);
    $role = $user['role'];
    if (!in_array($role, ['admin', 'mechanic', 'client'], true)) {
        app_tasks_error('Roli i llogarisë nuk lejohet.', 403);
    }

    if ($method === 'GET') {
        $taskSql = 'SELECT t.id, t.vehicle_id, t.vehicle_plate, t.vehicle_description,
                           t.customer_user_id, t.booking_id, t.title, t.status, t.price,
                           t.mechanic_id, t.mechanic_notes, t.replaced_parts, t.final_cost,
                           t.created_at, c.name AS customer_name, c.email AS customer_email,
                           m.name AS mechanic_name
                    FROM service_tasks t
                    LEFT JOIN users c ON c.id = t.customer_user_id
                    LEFT JOIN users m ON m.id = t.mechanic_id';
        if ($role === 'admin') {
            $taskSql .= ' ORDER BY t.created_at DESC, t.id DESC';
            $taskStatement = $db->prepare($taskSql);
            $taskStatement->execute();
        } elseif ($role === 'mechanic') {
            $taskSql .= ' WHERE t.mechanic_id = ? ORDER BY t.created_at DESC, t.id DESC';
            $taskStatement = $db->prepare($taskSql);
            $taskStatement->execute([(int) $user['id']]);
        } else {
            $taskSql .= ' WHERE t.customer_user_id = ?
                            OR (t.customer_user_id IS NULL AND
                                ((t.vehicle_id = ? AND ? > 0) OR (t.vehicle_plate = ? AND ? <> \'\')))
                          ORDER BY t.created_at DESC, t.id DESC';
            $taskStatement = $db->prepare($taskSql);
            $vehicleId = (int) ($user['vehicle_id'] ?? 0);
            $vehiclePlate = (string) ($user['vehicle_plate'] ?? '');
            $taskStatement->execute([
                (int) $user['id'],
                $vehicleId,
                $vehicleId,
                $vehiclePlate,
                $vehiclePlate,
            ]);
        }
        $tasks = $taskStatement->fetchAll();
        if ($role === 'client') {
            foreach ($tasks as &$task) {
                unset($task['mechanic_notes'], $task['replaced_parts']);
            }
            unset($task);
        }

        $bookingSql = 'SELECT b.id, b.user_id, b.service_id, b.customer_name,
                              b.customer_email, b.customer_phone, b.booking_date, b.vehicle,
                              b.message, b.status, b.admin_note, b.mechanic_id,
                              b.mechanic_notes, b.replaced_parts, b.final_cost, b.created_at,
                              s.name AS service_name, m.name AS mechanic_name,
                              t.id AS service_task_id, t.status AS service_task_status
                       FROM bookings b
                       LEFT JOIN services s ON s.id = b.service_id
                       LEFT JOIN users m ON m.id = b.mechanic_id
                       LEFT JOIN service_tasks t ON t.booking_id = b.id';
        $bookingParams = [];
        if ($role === 'mechanic') {
            $bookingSql .= ' WHERE b.mechanic_id = ?';
            $bookingParams[] = (int) $user['id'];
        } elseif ($role === 'client') {
            $bookingSql .= ' WHERE b.user_id = ?';
            $bookingParams[] = (int) $user['id'];
        }
        $bookingSql .= ' ORDER BY b.booking_date DESC, b.id DESC';
        $bookingStatement = $db->prepare($bookingSql);
        $bookingStatement->execute($bookingParams);
        $bookings = $bookingStatement->fetchAll();
        if ($role === 'client') {
            foreach ($bookings as &$booking) {
                unset($booking['mechanic_notes'], $booking['replaced_parts']);
            }
            unset($booking);
        }

        $catalogStatement = $db->prepare(
            'SELECT id, service_name, default_price
             FROM service_catalog ORDER BY service_name'
        );
        $catalogStatement->execute();
        $catalog = $catalogStatement->fetchAll();
        $mechanics = [];
        if ($role === 'admin') {
            $mechanicsStatement = $db->prepare(
                "SELECT id, name, email FROM users
                 WHERE role = 'mechanic' AND is_active = 1 ORDER BY name"
            );
            $mechanicsStatement->execute();
            $mechanics = $mechanicsStatement->fetchAll();
        }

        app_json_response([
            'success' => true,
            'data' => $tasks,
            'bookings' => $bookings,
            'catalog' => $catalog,
            'mechanics' => $mechanics,
        ]);
    }

    if (!in_array($method, ['POST', 'PUT', 'DELETE'], true)) {
        app_tasks_error('Metoda e kërkesës nuk lejohet.', 405);
    }
    if ($role === 'client') {
        app_tasks_error('Nuk keni leje për menaxhimin e punëve të servisit.', 403);
    }
    if ($method === 'POST' && $role !== 'admin') {
        app_tasks_error('Vetëm administratori mund të krijojë detyra.', 403);
    }
    if ($method === 'DELETE' && $role !== 'admin') {
        app_tasks_error('Vetëm administratori mund të fshijë detyra.', 403);
    }

    app_require_csrf();
    $data = app_request_data();

    if ($method === 'DELETE') {
        $id = app_tasks_id($data['id'] ?? null, 'ID e detyrës');
        if ($id === null) {
            app_tasks_error('ID e detyrës është e detyrueshme.', 400);
        }
        $delete = $db->prepare('DELETE FROM service_tasks WHERE id = ?');
        $delete->execute([$id]);
        if ($delete->rowCount() === 0) {
            app_tasks_error('Detyra nuk u gjet.', 404);
        }
        app_json_response(['success' => true, 'message' => 'Detyra u fshi me sukses.']);
    }

    if ($method === 'PUT') {
        $resource = $data['resource'] ?? 'task';
        $id = app_tasks_id($data['id'] ?? null, 'ID');
        if ($id === null) {
            app_tasks_error('ID është e detyrueshme.', 400);
        }

        if ($resource === 'booking') {
            $db->beginTransaction();
            $statement = $db->prepare('SELECT * FROM bookings WHERE id = ? FOR UPDATE');
            $statement->execute([$id]);
            $booking = $statement->fetch();
            if (!$booking) {
                $db->rollBack();
                app_tasks_error('Rezervimi nuk u gjet.', 404);
            }

            if ($role === 'admin') {
                if (!array_key_exists('mechanic_id', $data)) {
                    $db->rollBack();
                    app_tasks_error('Zgjedh mekanikun për caktim.', 400);
                }
                if ($booking['status'] === 'cancelled') {
                    $db->rollBack();
                    app_tasks_error('Nuk mund të caktohet mekanik te një rezervim i anuluar.', 409);
                }
                $mechanicId = app_tasks_mechanic($db, app_tasks_id($data['mechanic_id'], 'ID e mekanikut'));
                $db->prepare('UPDATE bookings SET mechanic_id = ? WHERE id = ?')
                    ->execute([$mechanicId, $id]);
                $db->prepare('UPDATE service_tasks SET mechanic_id = ? WHERE booking_id = ?')
                    ->execute([$mechanicId, $id]);
                $db->commit();
                app_json_response(['success' => true, 'message' => 'Mekaniku u caktua për rezervimin.']);
            }

            if ((int) ($booking['mechanic_id'] ?? 0) !== (int) $user['id']) {
                $db->rollBack();
                app_tasks_error('Rezervimi nuk ju është caktuar.', 404);
            }
            if ($booking['status'] === 'cancelled') {
                $db->rollBack();
                app_tasks_error('Rezervimi është anuluar dhe nuk mund të përditësohet.', 409);
            }

            $nextStatus = $booking['status'];
            if (array_key_exists('status', $data)) {
                $requestedStatus = $data['status'];
                $allowedTransitions = [
                    'pending' => ['in_progress'],
                    'confirmed' => ['in_progress'],
                    'in_progress' => ['completed'],
                ];
                if (!is_string($requestedStatus)
                    || !in_array($requestedStatus, ['pending', 'confirmed', 'in_progress', 'completed'], true)) {
                    $db->rollBack();
                    app_tasks_error('Statusi i rezervimit nuk është i vlefshëm.', 400);
                }
                if ($requestedStatus !== $booking['status']
                    && !in_array($requestedStatus, $allowedTransitions[$booking['status']] ?? [], true)) {
                    $db->rollBack();
                    app_tasks_error('Mekaniku mund të kalojë rezervimin nga pritja në proces dhe nga procesi në përfundim.', 403);
                }
                $nextStatus = $requestedStatus;
            }

            $notes = $booking['mechanic_notes'];
            $parts = $booking['replaced_parts'];
            $finalCost = $booking['final_cost'];
            if (array_key_exists('mechanic_notes', $data)) {
                if (!is_string($data['mechanic_notes']) || mb_strlen($data['mechanic_notes']) > 5000) {
                    $db->rollBack();
                    app_tasks_error('Shënimet teknike nuk mund të kalojnë 5000 karaktere.', 400);
                }
                $notes = trim($data['mechanic_notes']);
            }
            if (array_key_exists('replaced_parts', $data)) {
                if (!is_string($data['replaced_parts']) || mb_strlen($data['replaced_parts']) > 2000) {
                    $db->rollBack();
                    app_tasks_error('Përshkrimi i pjesëve nuk mund të kalojë 2000 karaktere.', 400);
                }
                $parts = trim($data['replaced_parts']);
            }
            if (array_key_exists('final_cost', $data)) {
                $finalCost = app_tasks_decimal($data['final_cost'], 'Kostoja finale');
            }
            if ($nextStatus === 'completed' && ($finalCost === null || (float) $finalCost <= 0)) {
                $db->rollBack();
                app_tasks_error('Vendos koston finale para se ta përfundosh rezervimin.', 422);
            }

            $db->prepare(
                'UPDATE bookings
                 SET status = ?, mechanic_notes = ?, replaced_parts = ?, final_cost = ?
                 WHERE id = ?'
            )->execute([$nextStatus, $notes, $parts, $finalCost, $id]);
            $linkedTask = $db->prepare(
                'SELECT id, status FROM service_tasks WHERE booking_id = ? FOR UPDATE'
            );
            $linkedTask->execute([$id]);
            $task = $linkedTask->fetch();
            if ($task) {
                $taskStatus = $nextStatus === 'completed'
                    ? 'DONE'
                    : ($nextStatus === 'in_progress' ? 'IN_PROGRESS' : $task['status']);
                $db->prepare(
                    'UPDATE service_tasks
                     SET status = ?, mechanic_notes = ?, replaced_parts = ?, final_cost = ?,
                         price = CASE WHEN ? IS NULL THEN price ELSE ? END
                     WHERE id = ? AND mechanic_id = ?'
                )->execute([
                    $taskStatus,
                    $notes,
                    $parts,
                    $finalCost,
                    $finalCost,
                    $finalCost,
                    (int) $task['id'],
                    (int) $user['id'],
                ]);
            }
            $db->commit();
            app_json_response(['success' => true, 'message' => 'Puna e rezervimit u ruajt në databazë.']);
        }

        if ($resource !== 'task') {
            app_tasks_error('Lloji i të dhënave nuk është i vlefshëm.', 400);
        }
        $db->beginTransaction();
        $statement = $db->prepare('SELECT * FROM service_tasks WHERE id = ? FOR UPDATE');
        $statement->execute([$id]);
        $task = $statement->fetch();
        if (!$task) {
            $db->rollBack();
            app_tasks_error('Detyra nuk u gjet.', 404);
        }
        if ($role === 'mechanic' && (int) ($task['mechanic_id'] ?? 0) !== (int) $user['id']) {
            $db->rollBack();
            app_tasks_error('Detyra nuk ju është caktuar.', 404);
        }
        if ($task['booking_id'] !== null) {
            $bookingCheck = $db->prepare('SELECT status FROM bookings WHERE id = ? FOR UPDATE');
            $bookingCheck->execute([(int) $task['booking_id']]);
            $linkedBooking = $bookingCheck->fetch();
            if ($linkedBooking && $linkedBooking['status'] === 'cancelled') {
                $db->rollBack();
                app_tasks_error('Rezervimi i lidhur është anuluar dhe nuk mund të përditësohet.', 409);
            }
        }

        $status = $task['status'];
        $mechanicId = $task['mechanic_id'] === null ? null : (int) $task['mechanic_id'];
        $notes = $task['mechanic_notes'];
        $parts = $task['replaced_parts'];
        $finalCost = $task['final_cost'];
        $price = $task['price'];

        if (array_key_exists('status', $data)) {
            if (!is_string($data['status'])
                || !in_array($data['status'], ['TODO', 'IN_PROGRESS', 'DONE'], true)) {
                $db->rollBack();
                app_tasks_error('Statusi i punës nuk është i vlefshëm.', 400);
            }
            $requestedStatus = $data['status'];
            if ($role === 'mechanic' && $requestedStatus !== $status) {
                $transitions = ['TODO' => ['IN_PROGRESS'], 'IN_PROGRESS' => ['DONE'], 'DONE' => []];
                if (!in_array($requestedStatus, $transitions[$status] ?? [], true)) {
                    $db->rollBack();
                    app_tasks_error('Mekaniku mund të kalojë punën nga pritja në proces dhe nga procesi në përfundim.', 403);
                }
            }
            $status = $requestedStatus;
        }
        if (array_key_exists('mechanic_notes', $data)) {
            if (!is_string($data['mechanic_notes']) || mb_strlen($data['mechanic_notes']) > 5000) {
                $db->rollBack();
                app_tasks_error('Shënimet teknike nuk mund të kalojnë 5000 karaktere.', 400);
            }
            $notes = trim($data['mechanic_notes']);
        }
        if (array_key_exists('replaced_parts', $data)) {
            if (!is_string($data['replaced_parts']) || mb_strlen($data['replaced_parts']) > 2000) {
                $db->rollBack();
                app_tasks_error('Përshkrimi i pjesëve nuk mund të kalojë 2000 karaktere.', 400);
            }
            $parts = trim($data['replaced_parts']);
        }
        if (array_key_exists('final_cost', $data)) {
            $finalCost = app_tasks_decimal($data['final_cost'], 'Kostoja finale');
            $price = $finalCost;
        }
        if ($role === 'admin' && array_key_exists('mechanic_id', $data)) {
            $mechanicId = app_tasks_mechanic($db, app_tasks_id($data['mechanic_id'], 'ID e mekanikut'));
        }
        if ($status === 'DONE' && $finalCost === null && (float) $price > 0) {
            $finalCost = number_format((float) $price, 2, '.', '');
        }
        if ($status === 'DONE' && ($finalCost === null || (float) $finalCost <= 0)) {
            $db->rollBack();
            app_tasks_error('Vendos koston finale para se ta përfundosh punën.', 422);
        }
        if ($status === $task['status']
            && $mechanicId === ($task['mechanic_id'] === null ? null : (int) $task['mechanic_id'])
            && $notes === $task['mechanic_notes']
            && $parts === $task['replaced_parts']
            && $finalCost === $task['final_cost']) {
            $db->rollBack();
            app_tasks_error('Nuk u dërgua asnjë ndryshim për ruajtje.', 400);
        }

        $db->prepare(
            'UPDATE service_tasks
             SET status = ?, mechanic_id = ?, mechanic_notes = ?, replaced_parts = ?,
                 final_cost = ?, price = ?
             WHERE id = ?'
        )->execute([$status, $mechanicId, $notes, $parts, $finalCost, $price, $id]);

        if ($task['booking_id'] !== null) {
            $bookingStatus = app_tasks_status_to_booking($status);
            app_tasks_sync_booking($db, (int) $task['booking_id'], [
                'mechanic_id' => $mechanicId,
                'mechanic_notes' => $notes,
                'replaced_parts' => $parts,
                'final_cost' => $finalCost,
                'booking_status' => $bookingStatus,
                'mechanic_changed' => $role === 'admin' && array_key_exists('mechanic_id', $data),
            ]);
        }
        $db->commit();
        app_json_response(['success' => true, 'message' => 'Puna dhe të dhënat teknike u ruajtën.']);
    }

    $title = trim((string) ($data['title'] ?? ''));
    if ($title === '' || mb_strlen($title) > 255) {
        app_tasks_error('Titulli i detyrës është i detyrueshëm.', 400);
    }

    $vehicleId = app_tasks_id($data['vehicle_id'] ?? null, 'ID e veturës');
    $customerUserId = app_tasks_id($data['customer_user_id'] ?? null, 'ID e klientit');
    $bookingId = app_tasks_id($data['booking_id'] ?? null, 'ID e rezervimit');
    $mechanicInput = $data['mechanic_id'] ?? $data['assigned_to'] ?? null;
    $mechanicId = app_tasks_mechanic($db, app_tasks_id($mechanicInput, 'ID e mekanikut'));
    $status = $data['status'] ?? 'TODO';
    if (!is_string($status) || !in_array($status, ['TODO', 'IN_PROGRESS', 'DONE'], true)) {
        app_tasks_error('Statusi i punës nuk është i vlefshëm.', 400);
    }
    $price = app_tasks_decimal($data['price'] ?? '', 'Çmimi', false);
    $vehiclePlate = strtoupper(trim((string) ($data['vehicle_plate'] ?? '')));
    $vehicleDescription = trim((string) ($data['vehicle_description'] ?? ''));
    if (strlen($vehiclePlate) > 30 || ($vehiclePlate !== '' && !preg_match('/\A[A-Z0-9 -]+\z/', $vehiclePlate))) {
        app_tasks_error('Targa nuk është e vlefshme.', 400);
    }
    if (mb_strlen($vehicleDescription) > 160) {
        app_tasks_error('Përshkrimi i veturës nuk mund të kalojë 160 karaktere.', 400);
    }

    $db->beginTransaction();
    if ($bookingId !== null) {
        $bookingStatement = $db->prepare(
            'SELECT id, user_id, vehicle, status, mechanic_id FROM bookings WHERE id = ? FOR UPDATE'
        );
        $bookingStatement->execute([$bookingId]);
        $booking = $bookingStatement->fetch();
        if (!$booking) {
            $db->rollBack();
            app_tasks_error('Rezervimi nuk u gjet.', 404);
        }
        if ($booking['status'] === 'cancelled') {
            $db->rollBack();
            app_tasks_error('Nuk mund të krijohet punë për një rezervim të anuluar.', 409);
        }
        if ($customerUserId !== null && $customerUserId !== (int) $booking['user_id']) {
            $db->rollBack();
            app_tasks_error('Klienti nuk përputhet me rezervimin.', 422);
        }
        $customerUserId = (int) $booking['user_id'];
        if ($mechanicId === null && $booking['mechanic_id'] !== null) {
            $mechanicId = app_tasks_mechanic($db, (int) $booking['mechanic_id']);
        }
        if ($vehicleDescription === '') {
            $vehicleDescription = trim((string) $booking['vehicle']);
        }
        $existing = $db->prepare('SELECT id FROM service_tasks WHERE booking_id = ? LIMIT 1');
        $existing->execute([$bookingId]);
        if ($existing->fetchColumn()) {
            $db->rollBack();
            app_tasks_error('Për këtë rezervim ekziston tashmë puna e servisit.', 409);
        }
    }

    if ($customerUserId !== null) {
        $customerStatement = $db->prepare(
            "SELECT id, vehicle_id, vehicle_plate
             FROM users WHERE id = ? AND role = 'client' AND is_active = 1"
        );
        $customerStatement->execute([$customerUserId]);
        $customer = $customerStatement->fetch();
        if (!$customer) {
            $db->rollBack();
            app_tasks_error('Zgjedh një llogari klienti aktive.', 422);
        }
        if ($vehicleId === null && $customer['vehicle_id'] !== null) {
            $vehicleId = (int) $customer['vehicle_id'];
        }
        if ($vehiclePlate === '' && !empty($customer['vehicle_plate'])) {
            $vehiclePlate = strtoupper(trim((string) $customer['vehicle_plate']));
        }
    }
    if ($vehicleId === null && $vehiclePlate === '' && $customerUserId === null) {
        $db->rollBack();
        app_tasks_error('Lidh detyrën me një klient ose me një automjet.', 400);
    }

    $vehicleId = $vehicleId ?? 0;
    $insert = $db->prepare(
        'INSERT INTO service_tasks
            (vehicle_id, vehicle_plate, vehicle_description, customer_user_id, booking_id,
             mechanic_id, title, status, price, final_cost)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $insert->execute([
        $vehicleId,
        $vehiclePlate === '' ? null : $vehiclePlate,
        $vehicleDescription,
        $customerUserId,
        $bookingId,
        $mechanicId,
        $title,
        $status,
        $price,
        $price,
    ]);
    $taskId = (int) $db->lastInsertId();

    if ($bookingId !== null) {
        $bookingStatus = app_tasks_status_to_booking($status);
        $db->prepare(
            'UPDATE bookings
             SET mechanic_id = ?, final_cost = ?, status = COALESCE(?, status)
             WHERE id = ?'
        )->execute([$mechanicId, $price, $bookingStatus, $bookingId]);
    }
    $db->commit();

    app_json_response([
        'success' => true,
        'message' => 'Detyra u ruajt në databazë.',
        'task_id' => $taskId,
    ], 201);
} catch (PDOException $error) {
    if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
        $db->rollBack();
    }
    if ($error->getCode() === '23000') {
        app_tasks_error('Kjo punë është regjistruar tashmë ose të dhënat lidhen me një rekord që mungon.', 409);
    }
    app_api_error($error);
} catch (Throwable $error) {
    if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
        $db->rollBack();
    }
    app_api_error($error);
}
