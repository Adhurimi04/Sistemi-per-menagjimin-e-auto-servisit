<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
app_start_session();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function app_auth_password_columns(PDO $db): array
{
    $columns = $db->query('SHOW COLUMNS FROM users')->fetchAll(PDO::FETCH_COLUMN);
    $passwordColumns = array_values(array_intersect(['password_hash', 'password'], $columns));
    if (!$passwordColumns) {
        throw new RuntimeException('The users table needs a password_hash or password column.');
    }

    return $passwordColumns;
}

try {
    $db = app_database();
    $action = $_GET['action'] ?? '';

    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'csrf') {
        app_json_response(['csrfToken' => app_csrf_token()]);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'me') {
        app_json_response(['user' => app_current_user($db)]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        app_json_response(['error' => 'Metoda nuk lejohet.'], 405);
    }
    app_require_csrf();
    $data = app_request_data();

    if ($action === 'register') {
        $name = trim((string) ($data['name'] ?? ''));
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $phone = trim((string) ($data['phone'] ?? ''));
        $password = (string) ($data['password'] ?? '');

        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            app_json_response(['error' => 'Emri duhet të ketë 2 deri në 120 karaktere.'], 422);
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            app_json_response(['error' => 'Shkruaj një adresë emaili të vlefshme.'], 422);
        }
        if (mb_strlen($phone) < 5 || mb_strlen($phone) > 40) {
            app_json_response(['error' => 'Shkruaj numrin e telefonit.'], 422);
        }
        if (strlen($password) < 10 || strlen($password) > 72) {
            app_json_response(['error' => 'Fjalëkalimi duhet të ketë 10 deri në 72 karaktere.'], 422);
        }

        $passwordColumns = app_auth_password_columns($db);
        $columnList = implode(', ', array_map(
            static fn (string $column): string => '`' . $column . '`',
            $passwordColumns
        ));
        $placeholders = implode(', ', array_fill(0, count($passwordColumns), '?'));
        $statement = $db->prepare(
            "INSERT INTO users (name, email, phone, {$columnList}) VALUES (?, ?, ?, {$placeholders})"
        );
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        try {
            $statement->execute(array_merge(
                [$name, $email, $phone],
                array_fill(0, count($passwordColumns), $passwordHash)
            ));
        } catch (PDOException $error) {
            if ($error->getCode() === '23000') {
                app_json_response(['error' => 'Ky email është regjistruar tashmë.'], 409);
            }
            throw $error;
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $db->lastInsertId();
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        app_json_response(['message' => 'Llogaria u krijua me sukses.'], 201);
    }

    if ($action === 'login') {
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $password = (string) ($data['password'] ?? '');
        $passwordColumns = app_auth_password_columns($db);
        $columnList = implode(', ', array_map(
            static fn (string $column): string => '`' . $column . '`',
            $passwordColumns
        ));
        $statement = $db->prepare(
            "SELECT id, is_active, {$columnList} FROM users WHERE email = ?"
        );
        $statement->execute([$email]);
        $user = $statement->fetch();

        $passwordIsValid = false;
        if ($user) {
            foreach ($passwordColumns as $column) {
                if (is_string($user[$column] ?? null) && password_verify($password, $user[$column])) {
                    $passwordIsValid = true;
                    break;
                }
            }
        }
        if (!$user || !$passwordIsValid) {
            app_json_response(['error' => 'Emaili ose fjalëkalimi nuk është i saktë.'], 401);
        }
        if ((int) $user['is_active'] !== 1) {
            app_json_response(['error' => 'Kjo llogari është çaktivizuar nga administratori.'], 403);
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        app_json_response(['message' => 'U kyçe me sukses.']);
    }

    if ($action === 'logout') {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $parameters = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $parameters['path'], '', $parameters['secure'], $parameters['httponly']);
        }
        session_destroy();
        app_json_response(['message' => 'Dole nga llogaria.']);
    }

    app_json_response(['error' => 'Veprimi nuk u gjet.'], 404);
} catch (Throwable $error) {
    app_api_error($error);
}
