<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
app_start_session();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

try {
    $db = app_database();
    $method = $_SERVER['REQUEST_METHOD'];
    $user = null;
    if (!in_array($method, ['GET'], true) || !empty($_SESSION['user_id'])) {
        $user = app_require_user($db);
    }

    if ($method === 'GET') {
        $services = $db->prepare(
            'SELECT s.id, s.name, s.description, s.price, s.active,
                    p.id AS promotion_id, p.title AS promotion_title,
                    p.discount_percent, p.offer_price, p.starts_at, p.ends_at, p.active AS promotion_active
             FROM services s
             LEFT JOIN promotions p ON p.id = (
                 SELECT p2.id FROM promotions p2
                 JOIN services s2 ON s2.id = p2.service_id
                 WHERE p2.service_id = s.id AND p2.active = 1
                   AND p2.starts_at <= NOW() AND p2.ends_at >= NOW()
                  ORDER BY CASE WHEN p2.offer_price IS NOT NULL THEN p2.offer_price
                             ELSE s2.price * (1 - COALESCE(p2.discount_percent, 0) / 100) END ASC,
                         p2.id DESC LIMIT 1
             )
             WHERE s.active = 1
             ORDER BY s.name'
        );
        $services->execute();
        $publicServices = $services->fetchAll();
        foreach ($publicServices as &$service) {
            $base = (float) $service['price'];
            $activePrice = $base;
            if (!empty($service['promotion_active'])
                && (float) $service['discount_percent'] > 0) {
                $activePrice = $base * (1 - (float) $service['discount_percent'] / 100);
            } elseif (!empty($service['promotion_active'])
                && (float) $service['offer_price'] > 0) {
                $activePrice = (float) $service['offer_price'];
            }
            $service['current_price'] = number_format($activePrice, 2, '.', '');
        }
        unset($service);

        if ($user && $user['role'] === 'admin') {
            $allServices = $db->query(
                'SELECT id, name, description, price, active, created_at, updated_at
                 FROM services ORDER BY name'
            )->fetchAll();
            $promotions = $db->query(
                'SELECT p.id, p.service_id, s.name AS service_name, p.title,
                        p.discount_percent, p.offer_price, p.starts_at, p.ends_at,
                        p.active, p.created_at
                 FROM promotions p
                 JOIN services s ON s.id = p.service_id
                 ORDER BY p.ends_at DESC'
            )->fetchAll();
            app_json_response([
                'success' => true,
                'services' => $allServices,
                'public_services' => $publicServices,
                'promotions' => $promotions,
            ]);
        }
        app_json_response(['success' => true, 'services' => $publicServices]);
    }

    app_require_csrf();
    app_require_admin($user);
    $data = app_request_data();
    $resource = (string) ($data['resource'] ?? 'service');

    if ($resource === 'service' && $method === 'POST') {
        $name = trim((string) ($data['name'] ?? ''));
        $description = trim((string) ($data['description'] ?? ''));
        $price = filter_var($data['price'] ?? null, FILTER_VALIDATE_FLOAT);
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120
            || mb_strlen($description) > 500 || $price === false || $price < 0) {
            app_json_response(['error' => 'Emri, përshkrimi ose çmimi i shërbimit nuk është i vlefshëm.'], 422);
        }
        $statement = $db->prepare(
            'INSERT INTO services (name, description, price, active) VALUES (?, ?, ?, 1)'
        );
        try {
            $statement->execute([$name, $description, number_format((float) $price, 2, '.', '')]);
        } catch (PDOException $error) {
            if ($error->getCode() === '23000') {
                app_json_response(['error' => 'Ekziston tashmë një shërbim me këtë emër.'], 409);
            }
            throw $error;
        }
        app_json_response(['success' => true, 'message' => 'Shërbimi u shtua.', 'id' => (int) $db->lastInsertId()], 201);
    }

    if ($resource === 'service' && $method === 'PUT') {
        $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
        $name = trim((string) ($data['name'] ?? ''));
        $description = trim((string) ($data['description'] ?? ''));
        $price = filter_var($data['price'] ?? null, FILTER_VALIDATE_FLOAT);
        $active = filter_var($data['active'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if (!$id || mb_strlen($name) < 2 || mb_strlen($name) > 120
            || mb_strlen($description) > 500 || $price === false || $price < 0 || $active === null) {
            app_json_response(['error' => 'Të dhënat e shërbimit nuk janë të vlefshme.'], 422);
        }
        $statement = $db->prepare(
            'UPDATE services SET name = ?, description = ?, price = ?, active = ? WHERE id = ?'
        );
        $statement->execute([$name, $description, number_format((float) $price, 2, '.', ''), $active ? 1 : 0, $id]);
        if ($statement->rowCount() === 0) {
            $check = $db->prepare('SELECT id FROM services WHERE id = ?');
            $check->execute([$id]);
            if (!$check->fetch()) {
                app_json_response(['error' => 'Shërbimi nuk u gjet.'], 404);
            }
        }
        app_json_response(['success' => true, 'message' => 'Shërbimi u përditësua.']);
    }

    if ($resource === 'service' && $method === 'DELETE') {
        $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id) {
            app_json_response(['error' => 'ID e shërbimit nuk është e vlefshme.'], 422);
        }
        $bookingCheck = $db->prepare('SELECT id FROM bookings WHERE service_id = ? LIMIT 1');
        $bookingCheck->execute([$id]);
        if ($bookingCheck->fetch()) {
            app_json_response(['error' => 'Shërbimi lidhet me rezervime; çaktivizoje në vend që ta fshish.'], 409);
        }

        $db->beginTransaction();
        try {
            $db->prepare('DELETE FROM promotions WHERE service_id = ?')->execute([$id]);
            $statement = $db->prepare('DELETE FROM services WHERE id = ?');
            $statement->execute([$id]);
            if ($statement->rowCount() === 0) {
                $db->rollBack();
                app_json_response(['error' => 'Shërbimi nuk u gjet.'], 404);
            }
            $db->commit();
        } catch (PDOException $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            if ($error->getCode() === '23000') {
                app_json_response(['error' => 'Shërbimi lidhet me rezervime; çaktivizoje në vend që ta fshish.'], 409);
            }
            throw $error;
        }
        app_json_response(['success' => true, 'message' => 'Shërbimi u fshi.']);
    }

    if ($resource === 'promotion' && $method === 'POST') {
        $serviceId = filter_var($data['service_id'] ?? null, FILTER_VALIDATE_INT);
        $title = trim((string) ($data['title'] ?? ''));
        $discountRaw = $data['discount_percent'] ?? null;
        $offerPriceRaw = $data['offer_price'] ?? null;
        $discount = $discountRaw === null || $discountRaw === ''
            ? null : filter_var($discountRaw, FILTER_VALIDATE_FLOAT);
        $offerPrice = $offerPriceRaw === null || $offerPriceRaw === ''
            ? null : filter_var($offerPriceRaw, FILTER_VALIDATE_FLOAT);
        $startsAt = trim((string) ($data['starts_at'] ?? date('Y-m-d H:i:s')));
        $endsAt = trim((string) ($data['ends_at'] ?? ''));
        $active = filter_var($data['active'] ?? true, FILTER_VALIDATE_BOOLEAN);
        if (!$serviceId || mb_strlen($title) < 2 || mb_strlen($title) > 160
            || ($discount === null && $offerPrice === null)
            || $discount === false || $offerPrice === false
            || ($discount !== null && ($discount <= 0 || $discount > 100))
            || ($offerPrice !== null && $offerPrice <= 0)
            || ($discount !== null && $offerPrice !== null)
            || strtotime($startsAt) === false || strtotime($endsAt) === false
            || strtotime($endsAt) < strtotime($startsAt)) {
            app_json_response(['error' => 'Të dhënat e ofertës nuk janë të vlefshme.'], 422);
        }
        $serviceCheck = $db->prepare('SELECT id FROM services WHERE id = ?');
        $serviceCheck->execute([$serviceId]);
        if (!$serviceCheck->fetch()) {
            app_json_response(['error' => 'Shërbimi i zgjedhur nuk ekziston.'], 404);
        }
        $statement = $db->prepare(
            'INSERT INTO promotions
             (service_id, title, discount_percent, offer_price, starts_at, ends_at, active)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $statement->execute([
            $serviceId,
            $title,
            $discount,
            $offerPrice,
            date('Y-m-d H:i:s', strtotime($startsAt)),
            date('Y-m-d H:i:s', strtotime($endsAt)),
            $active ? 1 : 0,
        ]);
        app_json_response(['success' => true, 'message' => 'Oferta u krijua.', 'id' => (int) $db->lastInsertId()], 201);
    }

    if ($resource === 'promotion' && in_array($method, ['PUT', 'PATCH'], true)) {
        $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
        $active = array_key_exists('active', $data)
            ? filter_var($data['active'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) : null;
        if (!$id) {
            app_json_response(['error' => 'ID e ofertës nuk është e vlefshme.'], 422);
        }
        if ($active !== null) {
            $statement = $db->prepare('UPDATE promotions SET active = ? WHERE id = ?');
            $statement->execute([$active ? 1 : 0, $id]);
        } else {
            app_json_response(['error' => 'Duhet të dërgohet gjendja aktive e ofertës.'], 422);
        }
        app_json_response(['success' => true, 'message' => 'Oferta u përditësua.']);
    }

    if ($resource === 'promotion' && $method === 'DELETE') {
        $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id) {
            app_json_response(['error' => 'ID e ofertës nuk është e vlefshme.'], 422);
        }
        $statement = $db->prepare('DELETE FROM promotions WHERE id = ?');
        $statement->execute([$id]);
        app_json_response(['success' => true, 'message' => 'Oferta u fshi.']);
    }

    app_json_response(['error' => 'Metoda ose burimi nuk njihet.'], 405);
} catch (Throwable $error) {
    app_api_error($error);
}
