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

function app_chatbot_client_ip(): string
{
    $remote = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    return is_string($remote) && filter_var($remote, FILTER_VALIDATE_IP)
        ? $remote : '0.0.0.0';
}

try {
    $db = app_database();
    $method = $_SERVER['REQUEST_METHOD'];
    $user = app_current_user($db);

    if ($method === 'GET') {
        $used = 0;
        if ($user) {
            $statement = $db->prepare(
                'SELECT request_count, window_start,
                        (window_start <= DATE_SUB(NOW(), INTERVAL 24 HOUR)) AS expired
                 FROM chatbot_usage
                 WHERE user_id = ? LIMIT 1'
            );
            $statement->execute([(int) $user['id']]);
        } else {
            $ipHash = hash('sha256', app_chatbot_client_ip());
            if (empty($_SESSION['chatbot_session_key'])) {
                $_SESSION['chatbot_session_key'] = bin2hex(random_bytes(16));
            }
            $sessionKey = hash('sha256', (string) $_SESSION['chatbot_session_key']);
            $statement = $db->prepare(
                'SELECT request_count, window_start,
                        (window_start <= DATE_SUB(NOW(), INTERVAL 24 HOUR)) AS expired
                 FROM chatbot_usage
                 WHERE ip_hash = ? AND session_key = ? LIMIT 1'
            );
            $statement->execute([$ipHash, $sessionKey]);
        }
        $usage = $statement->fetch();
        if ($usage && (int) $usage['expired'] === 0) {
            $used = (int) $usage['request_count'];
        }
        app_json_response([
            'success' => true,
            'used' => $used,
            'remaining' => max(0, 3 - $used),
            'limit' => 3,
        ]);
    }

    if ($method !== 'POST') {
        app_json_response(['error' => 'Metoda nuk lejohet.'], 405);
    }
    app_require_csrf();
    $data = app_request_data();
    $question = trim((string) ($data['message'] ?? $data['question'] ?? ''));
    if ($question === '' || mb_strlen($question) > 1000) {
        app_json_response(['error' => 'Shkruaj një pyetje deri në 1000 karaktere.'], 422);
    }

    $db->beginTransaction();
    $now = (string) $db->query('SELECT NOW()')->fetchColumn();
    if ($user) {
        $db->prepare(
            'INSERT INTO chatbot_usage (user_id, window_start, request_count)
             VALUES (?, ?, 0) ON DUPLICATE KEY UPDATE id = id'
        )->execute([(int) $user['id'], $now]);
        $statement = $db->prepare(
            'SELECT id, request_count, window_start,
                    (window_start <= DATE_SUB(NOW(), INTERVAL 24 HOUR)) AS expired
             FROM chatbot_usage
             WHERE user_id = ? LIMIT 1 FOR UPDATE'
        );
        $statement->execute([(int) $user['id']]);
        $usage = $statement->fetch();
        $expired = (int) $usage['expired'] === 1;
        if (!$expired && (int) $usage['request_count'] >= 3) {
            $db->rollBack();
            app_json_response([
                'success' => false,
                'error' => 'Ke përdorur 3 pyetjet e lejuara për 24 orët e fundit.',
                'remaining' => 0,
                'limit' => 3,
            ], 429);
        }
        $used = $expired ? 1 : (int) $usage['request_count'] + 1;
        $db->prepare(
            'UPDATE chatbot_usage SET window_start = ?, request_count = ? WHERE id = ?'
        )->execute([$expired ? $now : $usage['window_start'], $used, (int) $usage['id']]);
    } else {
        $ipHash = hash('sha256', app_chatbot_client_ip());
        if (empty($_SESSION['chatbot_session_key'])) {
            $_SESSION['chatbot_session_key'] = bin2hex(random_bytes(16));
        }
        $sessionKey = hash('sha256', (string) $_SESSION['chatbot_session_key']);
        $db->prepare(
            'INSERT INTO chatbot_usage (ip_hash, session_key, window_start, request_count)
             VALUES (?, ?, ?, 0) ON DUPLICATE KEY UPDATE id = id'
        )->execute([$ipHash, $sessionKey, $now]);
        $statement = $db->prepare(
            'SELECT id, request_count, window_start,
                    (window_start <= DATE_SUB(NOW(), INTERVAL 24 HOUR)) AS expired
             FROM chatbot_usage
             WHERE ip_hash = ? AND session_key = ? LIMIT 1 FOR UPDATE'
        );
        $statement->execute([$ipHash, $sessionKey]);
        $usage = $statement->fetch();
        $expired = (int) $usage['expired'] === 1;
        if (!$expired && (int) $usage['request_count'] >= 3) {
            $db->rollBack();
            app_json_response([
                'success' => false,
                'error' => 'Ke përdorur 3 pyetjet e lejuara për 24 orët e fundit.',
                'remaining' => 0,
                'limit' => 3,
            ], 429);
        }
        $used = $expired ? 1 : (int) $usage['request_count'] + 1;
        $db->prepare(
            'UPDATE chatbot_usage SET window_start = ?, request_count = ? WHERE id = ?'
        )->execute([$expired ? $now : $usage['window_start'], $used, (int) $usage['id']]);
    }
    $db->commit();

    $services = $db->query(
        'SELECT s.id, s.name, s.description, s.price,
                p.title AS promotion_title, p.discount_percent, p.offer_price,
                p.starts_at, p.ends_at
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
    )->fetchAll();

    $q = mb_strtolower($question);
    $matches = array_values(array_filter($services, static function (array $service) use ($q): bool {
        $haystack = mb_strtolower($service['name'] . ' ' . $service['description']);
        foreach (preg_split('/\s+/', $q) as $word) {
            if (mb_strlen($word) >= 4 && mb_strpos($haystack, $word) !== false) {
                return true;
            }
        }
        return mb_strpos($q, 'shërbim') !== false
            || mb_strpos($q, 'çmim') !== false
            || mb_strpos($q, 'ofert') !== false;
    }));

    $answer = '';
    $llmKey = getenv('AUTO_PRO_LLM_API_KEY');
    $llmEndpoint = getenv('AUTO_PRO_LLM_ENDPOINT') ?: 'https://api.openai.com/v1/chat/completions';
    $llmModel = getenv('AUTO_PRO_LLM_MODEL') ?: 'gpt-4o-mini';
    $endpointParts = is_string($llmEndpoint) ? parse_url($llmEndpoint) : false;
    if (is_string($llmKey) && $llmKey !== '' && function_exists('curl_init')
        && is_array($endpointParts) && ($endpointParts['scheme'] ?? '') === 'https') {
        $serviceFacts = array_map(static function (array $service): array {
            $price = (float) $service['price'];
            if (!empty($service['promotion_title'])) {
                if ((float) $service['discount_percent'] > 0) {
                    $price *= 1 - (float) $service['discount_percent'] / 100;
                } elseif ($service['offer_price'] !== null) {
                    $price = (float) $service['offer_price'];
                }
            }
            return [
                'service' => $service['name'],
                'description' => $service['description'],
                'price_eur' => number_format($price, 2, '.', ''),
                'promotion' => $service['promotion_title'],
            ];
        }, $services);
        $requestBody = json_encode([
            'model' => $llmModel,
            'messages' => [
                [
                    'role' => 'system',
                    'content' => 'Përgjigju shkurt në shqip. Përdor vetëm të dhënat e servisit në kontekst; mos shpik çmime, oferta ose rezervime. Nëse konteksti nuk e përmban përgjigjen, thuaj se duhet kontaktuar servisi. Konteksti: ' . json_encode($serviceFacts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ],
                ['role' => 'user', 'content' => $question],
            ],
            'temperature' => 0.2,
            'max_tokens' => 240,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (is_string($requestBody)) {
            $curl = curl_init($llmEndpoint);
            curl_setopt_array($curl, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT => 8,
                CURLOPT_HTTPHEADER => [
                    'Authorization: Bearer ' . $llmKey,
                    'Content-Type: application/json',
                ],
                CURLOPT_POSTFIELDS => $requestBody,
            ]);
            $llmResponse = curl_exec($curl);
            $llmStatus = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
            curl_close($curl);
            if (is_string($llmResponse) && $llmStatus >= 200 && $llmStatus < 300) {
                $decodedResponse = json_decode($llmResponse, true);
                $candidate = $decodedResponse['choices'][0]['message']['content'] ?? '';
                if (is_string($candidate) && trim($candidate) !== '') {
                    $answer = mb_substr(trim($candidate), 0, 4000);
                }
            }
        }
    }

    if ($answer === '') {
        $wanted = $matches ?: array_slice($services, 0, 5);
        if (!$wanted) {
            $answer = 'Aktualisht nuk ka shërbime aktive në katalog.';
        } elseif (mb_strpos($q, 'ofert') !== false || mb_strpos($q, 'zbritj') !== false) {
            $lines = [];
            foreach ($wanted as $service) {
                $base = (float) $service['price'];
                $price = $base;
                $offer = '';
                if (!empty($service['promotion_title'])) {
                    $offer = $service['promotion_title'];
                    if ((float) $service['discount_percent'] > 0) {
                        $price = $base * (1 - (float) $service['discount_percent'] / 100);
                    } elseif ((float) $service['offer_price'] > 0) {
                        $price = (float) $service['offer_price'];
                    }
                }
                $lines[] = $service['name'] . ': ' . number_format($price, 2, '.', '') . ' €' .
                    ($offer !== '' ? ' (ofertë: ' . $offer . ')' : '');
            }
            $answer = "Informacioni aktual i ofertave dhe çmimeve:\n" . implode("\n", $lines);
        } else {
            $lines = [];
            foreach ($wanted as $service) {
                $price = (float) $service['price'];
                if (!empty($service['promotion_title'])) {
                    if ((float) $service['discount_percent'] > 0) {
                        $price *= 1 - (float) $service['discount_percent'] / 100;
                    } elseif ((float) $service['offer_price'] > 0) {
                        $price = (float) $service['offer_price'];
                    }
                }
                $lines[] = $service['name'] . ' – ' . number_format($price, 2, '.', '') . ' €';
            }
            $answer = "Shërbimet që mund të ndihmojnë:\n" . implode("\n", $lines) .
                "\nPër rezervim, përdor formularin në faqen kryesore.";
        }
    }

    app_json_response([
        'success' => true,
        'answer' => $answer,
        'used' => $used,
        'remaining' => max(0, 3 - $used),
        'limit' => 3,
    ]);
} catch (Throwable $error) {
    if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
        $db->rollBack();
    }
    app_api_error($error);
}
