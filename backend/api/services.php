<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
app_start_session();

try {
    $db = app_database();
    $method = $_SERVER['REQUEST_METHOD'];
    $user = $method === 'GET' && !isset($_SESSION['user_id'])
        ? null
        : app_require_user($db);

    if ($method === 'GET') {
                $admin = $user && $user['role'] === 'admin';
                $statement = $db->query(
                        'SELECT s.id, s.name, s.description, s.price, s.active,
                                        p.title AS promotion_title, p.discount_percent, p.offer_price
                         FROM services s
                         LEFT JOIN promotions p ON p.id = (
                               SELECT p2.id FROM promotions p2
                               JOIN services s2 ON s2.id = p2.service_id
                             WHERE p2.service_id = s.id AND p2.active = 1
                                 AND p2.starts_at <= NOW() AND p2.ends_at >= NOW()
                              ORDER BY CASE WHEN p2.offer_price IS NOT NULL THEN p2.offer_price
                                         ELSE s2.price * (1 - COALESCE(p2.discount_percent, 0) / 100) END ASC,
                                     p2.id DESC LIMIT 1
                         )' . ($admin ? '' : ' WHERE s.active = 1') . ' ORDER BY s.name'
                );
                $services = $statement->fetchAll();
                foreach ($services as &$service) {
                        $price = (float) $service['price'];
                        if (!empty($service['promotion_title'])) {
                                if ((float) $service['discount_percent'] > 0) {
                                        $price *= 1 - (float) $service['discount_percent'] / 100;
                                } elseif ((float) $service['offer_price'] >= 0 && $service['offer_price'] !== null) {
                                        $price = (float) $service['offer_price'];
                                }
                        }
                        $service['current_price'] = number_format($price, 2, '.', '');
                }
                unset($service);
        app_json_response(['services' => $services]);
    }

    app_require_csrf();
    app_require_admin($user);
    $data = app_request_data();

    if ($method === 'POST') {
        $name = trim((string) ($data['name'] ?? ''));
        $description = trim((string) ($data['description'] ?? ''));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120 || mb_strlen($description) > 500) {
            app_json_response(['error' => 'Plotëso emrin e shërbimit (2–120 karaktere) dhe përshkrimin (deri 500).'], 422);
        }
        try {
            $statement = $db->prepare('INSERT INTO services (name, description) VALUES (?, ?)');
            $statement->execute([$name, $description]);
        } catch (PDOException $error) {
            if ($error->getCode() === '23000') {
                app_json_response(['error' => 'Ekziston tashmë një shërbim me këtë emër.'], 409);
            }
            throw $error;
        }
        app_json_response(['message' => 'Shërbimi u shtua.'], 201);
    }

    if ($method === 'PATCH') {
        $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
        $active = filter_var($data['active'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if (!$id || $active === null) {
            app_json_response(['error' => 'Të dhënat e shërbimit nuk janë të vlefshme.'], 422);
        }
        $statement = $db->prepare('UPDATE services SET active = ? WHERE id = ?');
        $statement->execute([$active ? 1 : 0, $id]);
        if ($statement->rowCount() === 0) {
            $check = $db->prepare('SELECT id FROM services WHERE id = ?');
            $check->execute([$id]);
            if (!$check->fetch()) {
                app_json_response(['error' => 'Shërbimi nuk u gjet.'], 404);
            }
        }
        app_json_response(['message' => 'Shërbimi u përditësua.']);
    }

    app_json_response(['error' => 'Metoda nuk lejohet.'], 405);
} catch (Throwable $error) {
    app_api_error($error);
}
