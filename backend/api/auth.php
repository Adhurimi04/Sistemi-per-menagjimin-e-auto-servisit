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

function app_auth_base64url_decode(string $value): string|false
{
    $padding = strlen($value) % 4;
    if ($padding !== 0) {
        $value .= str_repeat('=', 4 - $padding);
    }
    return base64_decode(strtr($value, '-_', '+/'), true);
}

function app_auth_firebase_certificates(): array
{
    static $certificates = null;
    static $loadedAt = 0;
    if (is_array($certificates) && time() - $loadedAt < 3600) {
        return $certificates;
    }
    $cacheKey = 'autopro_firebase_x509_certificates';
    if (function_exists('apcu_fetch')) {
        $cached = apcu_fetch($cacheKey, $cacheHit);
        if ($cacheHit && is_array($cached)) {
            $certificates = $cached;
            $loadedAt = time();
            return $certificates;
        }
    }

    $url = 'https://www.googleapis.com/service_accounts/v1/metadata/x509/securetoken@system.gserviceaccount.com';
    $response = false;
    if (function_exists('curl_init')) {
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);
        $response = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
        if (!is_string($response) || $status < 200 || $status >= 300) {
            $response = false;
        }
    }
    if (!is_string($response)) {
        $context = stream_context_create([
            'http' => ['timeout' => 8, 'header' => "Accept: application/json\r\n"],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $response = @file_get_contents($url, false, $context);
    }

    $decoded = is_string($response) ? json_decode($response, true) : null;
    if (!is_array($decoded) || !$decoded) {
        throw new RuntimeException('Could not retrieve Firebase token signing certificates.');
    }
    $certificates = $decoded;
    $loadedAt = time();
    if (function_exists('apcu_store')) {
        apcu_store($cacheKey, $certificates, 3600);
    }
    return $certificates;
}

function app_auth_verify_firebase_token(string $token, string $expectedUid, string $expectedEmail, bool $requireVerified): array
{
    $parts = explode('.', $token);
    if (count($parts) !== 3) {
        app_json_response(['error' => 'Tokeni i Firebase nuk është i vlefshëm.'], 401);
    }
    [$encodedHeader, $encodedPayload, $encodedSignature] = $parts;
    $header = json_decode((string) app_auth_base64url_decode($encodedHeader), true);
    $claims = json_decode((string) app_auth_base64url_decode($encodedPayload), true);
    $signature = app_auth_base64url_decode($encodedSignature);
    if (!is_array($header) || !is_array($claims) || !is_string($signature)
        || ($header['alg'] ?? '') !== 'RS256' || !is_string($header['kid'] ?? null)) {
        app_json_response(['error' => 'Tokeni i Firebase nuk është i vlefshëm.'], 401);
    }

    $projectId = app_firebase_project_id();
    $now = time();
    $email = strtolower(trim((string) ($claims['email'] ?? '')));
    $verified = in_array($claims['email_verified'] ?? false, [true, 1, 'true'], true);
    if (($claims['aud'] ?? null) !== $projectId
        || ($claims['iss'] ?? null) !== 'https://securetoken.google.com/' . $projectId
        || !is_string($claims['sub'] ?? null)
        || !hash_equals($expectedUid, (string) $claims['sub'])
        || $expectedUid === ''
        || $email === ''
        || !hash_equals(strtolower($expectedEmail), $email)
        || !isset($claims['exp'], $claims['iat'])
        || !is_numeric($claims['exp']) || !is_numeric($claims['iat'])
        || (int) $claims['exp'] < $now - 60
        || (int) $claims['iat'] > $now + 60
        || (int) $claims['exp'] <= (int) $claims['iat']
        || (int) $claims['exp'] - (int) $claims['iat'] > 3660
        || ($requireVerified && !$verified)) {
        app_json_response([
            'error' => $requireVerified
                ? 'Tokeni ose emaili i verifikuar i Firebase nuk përputhet.'
                : 'Tokeni i Firebase nuk përputhet me llogarinë.',
        ], 401);
    }

    $certificates = app_auth_firebase_certificates();
    $certificate = $certificates[$header['kid']] ?? null;
    if (!is_string($certificate)
        || openssl_verify($encodedHeader . '.' . $encodedPayload, $signature, $certificate, OPENSSL_ALGO_SHA256) !== 1) {
        app_json_response(['error' => 'Nënshkrimi i tokenit të Firebase nuk është i vlefshëm.'], 401);
    }

    $claims['email'] = $email;
    $claims['email_verified'] = $verified;
    return $claims;
}

function app_auth_login_session(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['role'] = (string) $user['role'];
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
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

    if ($action === 'register_firebase') {
        $firstName = trim((string) ($data['first_name'] ?? ''));
        $lastName = trim((string) ($data['last_name'] ?? ''));
        $name = trim($firstName . ' ' . $lastName);
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $phone = trim((string) ($data['phone'] ?? ''));
        $firebaseUid = trim((string) ($data['firebase_uid'] ?? ''));
        $idToken = (string) ($data['id_token'] ?? '');

        if (mb_strlen($firstName) < 1 || mb_strlen($firstName) > 60
            || mb_strlen($lastName) < 1 || mb_strlen($lastName) > 60
            || mb_strlen($name) > 120) {
            app_json_response(['error' => 'Shkruaj emrin dhe mbiemrin (maksimumi 120 karaktere).'], 422);
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            app_json_response(['error' => 'Shkruaj një adresë emaili të vlefshme.'], 422);
        }
        if (mb_strlen($phone) < 5 || mb_strlen($phone) > 40) {
            app_json_response(['error' => 'Shkruaj numrin e telefonit.'], 422);
        }
        if ($firebaseUid === '' || strlen($firebaseUid) > 128 || $idToken === '') {
            app_json_response(['error' => 'Të dhënat e llogarisë Firebase mungojnë.'], 422);
        }
        app_auth_verify_firebase_token($idToken, $firebaseUid, $email, false);

        $passwordColumns = app_auth_password_columns($db);
        $columnList = implode(', ', array_map(
            static fn (string $column): string => '`' . $column . '`',
            $passwordColumns
        ));
        $placeholders = implode(', ', array_fill(0, count($passwordColumns), '?'));
        $passwordHash = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
        $statement = $db->prepare(
            "INSERT INTO users (name, email, phone, {$columnList}, role, is_verified, firebase_uid)
             VALUES (?, ?, ?, {$placeholders}, 'client', 0, ?)"
        );
        try {
            $statement->execute(array_merge([$name, $email, $phone], array_fill(0, count($passwordColumns), $passwordHash), [$firebaseUid]));
        } catch (PDOException $error) {
            if ($error->getCode() === '23000') {
                app_json_response(['error' => 'Ky email është regjistruar tashmë.'], 409);
            }
            throw $error;
        }

        app_json_response([
            'success' => true,
            'verify_required' => true,
            'email' => $email,
            'message' => 'Regjistrimi u krye! Hapni Gmail-in tuaj (kontrolloni edhe dosjen Spam) dhe klikoni linkun e verifikimit përpara se të kyçeni.',
        ], 201);
    }

    if ($action === 'login_firebase') {
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $firebaseUid = trim((string) ($data['firebase_uid'] ?? ''));
        $idToken = (string) ($data['id_token'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $firebaseUid === '' || $idToken === '') {
            app_json_response(['error' => 'Të dhënat e hyrjes Firebase mungojnë.'], 422);
        }
        app_auth_verify_firebase_token($idToken, $firebaseUid, $email, true);

        $statement = $db->prepare('SELECT id, role, is_active, is_verified, firebase_uid FROM users WHERE email = ?');
        $statement->execute([$email]);
        $user = $statement->fetch();
        if (!$user) {
            app_json_response(['error' => 'Llogaria nuk u gjet në sistem. Regjistrohu ose kontakto administratorin.'], 404);
        }
        if ((int) $user['is_active'] !== 1) {
            app_json_response(['error' => 'Kjo llogari është çaktivizuar nga administratori.'], 403);
        }
        if (is_string($user['firebase_uid']) && $user['firebase_uid'] !== ''
            && !hash_equals($user['firebase_uid'], $firebaseUid)) {
            app_json_response(['error' => 'Kjo llogari është lidhur me një përdorues tjetër të Firebase.'], 409);
        }

        try {
            $db->prepare(
                'UPDATE users SET firebase_uid = ?, is_verified = 1,
                                  verified_at = COALESCE(verified_at, CURRENT_TIMESTAMP)
                 WHERE id = ?'
            )->execute([$firebaseUid, (int) $user['id']]);
        } catch (PDOException $error) {
            if ($error->getCode() === '23000') {
                app_json_response(['error' => 'Kjo llogari Firebase është lidhur me një përdorues tjetër.'], 409);
            }
            throw $error;
        }

        app_auth_login_session($user);
        app_json_response(['message' => 'U kyçe me sukses.']);
    }

    if ($action === 'login_admin_fallback') {
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $password = (string) ($data['password'] ?? '');
        $passwordColumns = app_auth_password_columns($db);
        $columnList = implode(', ', array_map(
            static fn (string $column): string => '`' . $column . '`',
            $passwordColumns
        ));
        $statement = $db->prepare(
            "SELECT id, role, is_active, is_verified, {$columnList} FROM users WHERE email = ?"
        );
        $statement->execute([$email]);
        $user = $statement->fetch();

        $passwordIsValid = false;
        if ($user && $user['role'] === 'admin'
            && (int) $user['is_active'] === 1 && (int) $user['is_verified'] === 1) {
            foreach ($passwordColumns as $column) {
                if (is_string($user[$column] ?? null) && password_verify($password, $user[$column])) {
                    $passwordIsValid = true;
                    break;
                }
            }
        }
        if (!$passwordIsValid) {
            app_json_response(['error' => 'Emaili ose fjalëkalimi nuk është i saktë.'], 401);
        }

        app_auth_login_session($user);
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
    if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
        $db->rollBack();
    }
    app_api_error($error);
}
