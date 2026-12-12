<?php
declare(strict_types=1);

// Shared hosting plans can disable mbstring. Keep the application from
// fatalling on otherwise valid pages while retaining UTF-8-aware behaviour
// whenever iconv/mbstring is available.
if (!function_exists('mb_substr')) {
    function mb_substr($string, $start, $length = null, $encoding = null): string {
        $string = (string)$string;
        $encoding = $encoding ?: 'UTF-8';
        if (function_exists('iconv_substr')) {
            $result = @iconv_substr($string, (int)$start, $length === null ? null : (int)$length, $encoding);
            if ($result !== false) return $result;
        }
        return $length === null ? substr($string, (int)$start) : substr($string, (int)$start, (int)$length);
    }
}
if (!function_exists('mb_strtolower')) {
    function mb_strtolower($string, $encoding = null): string {
        $string = strtolower((string)$string);
        return strtr($string, [
            'А'=>'а','Б'=>'б','В'=>'в','Г'=>'г','Ґ'=>'ґ','Д'=>'д','Е'=>'е','Є'=>'є','Ё'=>'ё','Ж'=>'ж','З'=>'з','И'=>'и','І'=>'і','Ї'=>'ї','Й'=>'й','К'=>'к','Л'=>'л','М'=>'м','Н'=>'н','О'=>'о','П'=>'п','Р'=>'р','С'=>'с','Т'=>'т','У'=>'у','Ф'=>'ф','Х'=>'х','Ц'=>'ц','Ч'=>'ч','Ш'=>'ш','Щ'=>'щ','Ъ'=>'ъ','Ы'=>'ы','Ь'=>'ь','Э'=>'э','Ю'=>'ю','Я'=>'я'
        ]);
    }
}
if (!function_exists('mb_strtoupper')) {
    function mb_strtoupper($string, $encoding = null): string {
        $string = strtoupper((string)$string);
        return strtr($string, [
            'а'=>'А','б'=>'Б','в'=>'В','г'=>'Г','ґ'=>'Ґ','д'=>'Д','е'=>'Е','є'=>'Є','ё'=>'Ё','ж'=>'Ж','з'=>'З','и'=>'И','і'=>'І','ї'=>'Ї','й'=>'Й','к'=>'К','л'=>'Л','м'=>'М','н'=>'Н','о'=>'О','п'=>'П','р'=>'Р','с'=>'С','т'=>'Т','у'=>'У','ф'=>'Ф','х'=>'Х','ц'=>'Ц','ч'=>'Ч','ш'=>'Ш','щ'=>'Щ','ъ'=>'Ъ','ы'=>'Ы','ь'=>'Ь','э'=>'Э','ю'=>'Ю','я'=>'Я'
        ]);
    }
}

function env(string $key, string $default=''): string {
    static $vars = null;
    if ($vars === null) {
        $vars = [];
        $path = dirname(__DIR__) . '/.env';
        if (is_file($path)) {
            foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
                [$k,$v] = explode('=', $line, 2);
                $vars[trim($k)] = trim($v, " \t\n\r\0\x0B\"'");
            }
        }
    }
    return $vars[$key] ?? $default;
}

if (env('APP_DEBUG','false') === 'true') {
    ini_set('display_errors','1');
    ini_set('display_startup_errors','1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors','0');
    ini_set('display_startup_errors','0');
    error_reporting(E_ALL);
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    if ($secure) ini_set('session.cookie_secure', '1');
    session_start();
}

function db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $dsn = 'mysql:host='.env('DB_HOST','127.0.0.1').';port='.env('DB_PORT','3306').';dbname='.env('DB_NAME','quiz').';charset=utf8mb4';
    $pdo = new PDO($dsn, env('DB_USER','root'), env('DB_PASS',''), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    // InfinityFree/legacy imports can have mixed collations. Force UTF-8
    // for every connection so newly saved Cyrillic/Ukrainian text is preserved.
    $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
    return $pdo;
}

/** OAuth provider configuration. Client secrets are read only from the private .env file. */
function quizspace_oauth_provider_config(string $provider): array {
    $provider = strtolower(trim($provider));
    if ($provider === 'google') {
        $clientId = trim(env('GOOGLE_OAUTH_CLIENT_ID', ''));
        $clientSecret = trim(env('GOOGLE_OAUTH_CLIENT_SECRET', ''));
        if ($clientId === '' || $clientSecret === '') {
            throw new RuntimeException('Вхід через Google ще не налаштований. Додайте GOOGLE_OAUTH_CLIENT_ID та GOOGLE_OAUTH_CLIENT_SECRET у приватний .env.');
        }
        return ['provider'=>'google', 'client_id'=>$clientId, 'client_secret'=>$clientSecret];
    }
    if ($provider === 'facebook') {
        $clientId = trim(env('FACEBOOK_OAUTH_APP_ID', ''));
        $clientSecret = trim(env('FACEBOOK_OAUTH_APP_SECRET', ''));
        if ($clientId === '' || $clientSecret === '') {
            throw new RuntimeException('Вхід через Facebook ще не налаштований. Додайте FACEBOOK_OAUTH_APP_ID та FACEBOOK_OAUTH_APP_SECRET у приватний .env.');
        }
        $version = trim(env('FACEBOOK_GRAPH_VERSION', 'v27.0'));
        if (!preg_match('/^v[0-9]+\\.[0-9]+$/', $version)) $version = 'v27.0';
        return ['provider'=>'facebook', 'client_id'=>$clientId, 'client_secret'=>$clientSecret, 'graph_version'=>$version];
    }
    throw new RuntimeException('Невідомий провайдер авторизації.');
}

/** Keep provider callbacks deterministic: this URL must exactly match the provider dashboard. */
function quizspace_oauth_redirect_uri(string $provider): string {
    return url('oauth-callback/' . strtolower($provider));
}

/** Create the additive mapping table without assuming the existing users.id column's signedness. */
function ensure_oauth_accounts_schema(): void {
    static $done = false;
    if ($done) return;
    db()->exec("CREATE TABLE IF NOT EXISTS oauth_accounts (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        user_id BIGINT UNSIGNED NOT NULL,
        provider VARCHAR(20) NOT NULL,
        provider_user_id VARCHAR(191) NOT NULL,
        provider_email VARCHAR(254) NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_oauth_provider_identity (provider, provider_user_id),
        UNIQUE KEY uq_oauth_user_provider (user_id, provider),
        KEY idx_oauth_user (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $done = true;
}

/** Minimal HTTPS-only OAuth HTTP client; validates TLS and never follows redirects with credentials. */
function quizspace_oauth_http(string $url, string $method = 'GET', array $params = [], string $bearer = ''): array {
    $parts = parse_url($url);
    if (!is_array($parts) || strtolower((string)($parts['scheme'] ?? '')) !== 'https' || empty($parts['host'])) {
        throw new RuntimeException('OAuth endpoint must use HTTPS.');
    }
    $method = strtoupper($method);
    $headers = ['Accept: application/json'];
    if ($bearer !== '') $headers[] = 'Authorization: Bearer ' . $bearer;
    $body = '';
    if ($method === 'GET') {
        if ($params) {
            $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        }
    } elseif ($method === 'POST') {
        $body = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
    } else {
        throw new RuntimeException('Unsupported OAuth request method.');
    }

    $status = 0;
    $raw = false;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 18,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_USERAGENT => 'QuizSpace-OAuth/1.0',
        ]);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $raw = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        if ($raw === false) throw new RuntimeException('Не вдалося зв’язатися з OAuth-провайдером. Перевірте HTTPS-з’єднання хостингу.' . ($curlError !== '' ? ' (' . $curlError . ')' : ''));
    } else {
        $context = stream_context_create([
            'http' => [
                'method'=>$method,
                'header'=>implode("\r\n", $headers),
                'content'=>$method === 'POST' ? $body : '',
                'timeout'=>18,
                'ignore_errors'=>true,
                'follow_location'=>0,
                'max_redirects'=>0,
            ],
            'ssl' => ['verify_peer'=>true, 'verify_peer_name'=>true],
        ]);
        $raw = @file_get_contents($url, false, $context);
        foreach (($http_response_header ?? []) as $line) {
            if (preg_match('~^HTTP/\\S+\\s+(\\d{3})~', $line, $m)) $status = (int)$m[1];
        }
        if ($raw === false) throw new RuntimeException('Хостинг не зміг виконати HTTPS-запит до OAuth-провайдера. Увімкніть cURL або allow_url_fopen з перевіркою SSL.');
    }
    $decoded = json_decode((string)$raw, true);
    if ($status < 200 || $status >= 300 || !is_array($decoded)) {
        // Do not echo provider payloads: they can contain diagnostics or credential-related data.
        throw new RuntimeException('OAuth-провайдер відхилив запит (HTTP ' . ($status ?: 'невідомо') . '). Перевірте Client ID, Secret, callback URL та налаштування застосунку.');
    }
    return $decoded;
}

function base_url(): string {
    $configured = trim(env('BASE_URL',''));
    if (env('AUTO_BASE_URL','false') === 'true' && !empty($_SERVER['HTTP_HOST'])) {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $base = $scheme . '://' . $_SERVER['HTTP_HOST'];
        $scriptDir = rtrim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
        if ($scriptDir !== '/' && $scriptDir !== '\\' && $scriptDir !== '.') $base .= $scriptDir;
        return rtrim($base,'/');
    }
    return rtrim($configured ?: env('APP_URL','http://localhost/quiz'), '/');
}
function url(string $path=''): string {
    return base_url() . ($path ? '/index.php?url='.rawurlencode(trim($path,'/')) : '/');
}

/** Build a correct URL for either an external image URL or an app-relative upload path. */
function asset_url(?string $path): string {
    $path = trim((string)$path);
    if ($path === '') return '';
    if (preg_match('~^https?://~i', $path)) return $path;
    return base_url() . '/' . ltrim($path, '/');
}
function redirect(string $path): never { header('Location: '.url($path)); exit; }
function e($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }

function csrf(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function request_exceeds_post_max_size(): bool {
    $rawLimit = trim((string)ini_get('post_max_size'));
    if ($rawLimit === '' || $rawLimit === '0') return false;
    $unit = strtolower(substr($rawLimit, -1));
    $limitBytes = (float)$rawLimit;
    if ($unit === 'g' || $unit === 'm' || $unit === 'k') $limitBytes *= 1024;
    if ($unit === 'g' || $unit === 'm') $limitBytes *= 1024;
    if ($unit === 'g') $limitBytes *= 1024;
    return $limitBytes > 0 && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $limitBytes;
}

function check_csrf(): void {
    // PHP clears $_POST and $_FILES completely when a multipart request exceeds
    // post_max_size. Detect that case before calling it a CSRF failure, so image
    // uploads fail with a useful message instead of silently losing the file.
    $rawLimit = trim((string)ini_get('post_max_size'));
    $unit = strtolower(substr($rawLimit, -1));
    $limitBytes = (float)$rawLimit;
    if ($unit === 'g' || $unit === 'm' || $unit === 'k') {
        $limitBytes *= 1024;
        if ($unit === 'g' || $unit === 'm') $limitBytes *= 1024;
        if ($unit === 'g') $limitBytes *= 1024;
    }
    $contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($limitBytes > 0 && $contentLength > $limitBytes) {
        $message = 'Запит із зображенням перевищує post_max_size на хостингу ('.($rawLimit ?: 'невідомо').'). Зменште файл або попросіть хостинг збільшити ліміт.';
        $accept = strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? ''));
        if (str_contains($accept, 'application/json') || strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest') {
            http_response_code(413);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok'=>false,'error'=>$message], JSON_UNESCAPED_UNICODE);
            exit;
        }
        flash($message);
        $requestedPath = trim((string)($_GET['url'] ?? 'home'), '/');
        redirect($requestedPath !== '' ? $requestedPath : 'home');
    }
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(419); exit('CSRF token mismatch');
    }
}
function flash(?string $msg=null): ?string {
    if ($msg !== null) { $_SESSION['flash']=$msg; return null; }
    $x=$_SESSION['flash']??null; unset($_SESSION['flash']); return $x;
}
function me(): ?array {
    if (empty($_SESSION['user_id'])) return null;
    static $u = false;
    if ($u === false) {
        $s=db()->prepare('SELECT * FROM users WHERE id=?');
        $s->execute([(int)$_SESSION['user_id']]);
        $u=$s->fetch() ?: null;
    }
    return $u;
}
function require_login(): array { $u=me(); if(!$u) redirect('login'); return $u; }
function require_role(string ...$roles): array {
    $u=require_login();
    if (!in_array($u['role'],$roles,true)) { http_response_code(403); exit('Доступ запрещён'); }
    return $u;
}
function can_manage_course(int $courseId, ?array $u): bool {
    if (!$u || empty($u['id']) || empty($u['role'])) return false;
    if ($u['role']==='admin') return true;
    $s=db()->prepare('SELECT 1 FROM courses WHERE id=? AND teacher_id=?');
    $s->execute([$courseId,$u['id']]);
    return (bool)$s->fetchColumn();
}
function can_access_course(int $courseId, ?array $u): bool {
    if (!$u || empty($u['id']) || empty($u['role'])) return false;
    if ($u['role']==='admin') return true;
    if ($u['role']==='teacher') return can_manage_course($courseId,$u);
    $s=db()->prepare("SELECT 1 FROM course_members WHERE course_id=? AND student_id=? AND status='active'");
    $s->execute([$courseId,$u['id']]);
    return (bool)$s->fetchColumn();
}
/** Per-user interface preferences. The schema is additive and leaves existing users intact. */
function ensure_user_preferences_schema(): void {
    static $done = false;
    if ($done) return;
    $pdo = db();
    // SHOW TABLES is scoped to the selected database and is supported by
    // restricted shared-hosting MySQL accounts without querying metadata
    // schemas. It also avoids CREATE TABLE on every request (DDL implicitly
    // commits transactions in MySQL).
    $check = $pdo->query("SHOW TABLES LIKE 'user_preferences'");
    if (!$check->fetchColumn()) {
        if ($pdo->inTransaction()) {
            throw new RuntimeException('Налаштування користувача ще не ініціалізовані. Повторіть дію після оновлення сторінки.');
        }
        $pdo->exec("CREATE TABLE IF NOT EXISTS user_preferences (
            user_id INT UNSIGNED NOT NULL,
            pref_key VARCHAR(60) NOT NULL,
            pref_value MEDIUMTEXT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (user_id, pref_key),
            KEY idx_user_preferences_key (pref_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
    $done = true;
}

function user_preferences(?array $user): array {
    $defaults = [
        'theme' => 'auto', 'accent' => '#6558e8', 'language' => 'uk',
        'background_path' => '', 'background_size' => 'cover',
        'background_position' => 'center center', 'background_overlay' => '0.32',
        'background_attribution' => ''
    ];
    if (!$user || empty($user['id'])) return $defaults;
    ensure_user_preferences_schema();
    $q = db()->prepare('SELECT pref_key,pref_value FROM user_preferences WHERE user_id=?');
    $q->execute([(int)$user['id']]);
    foreach ($q->fetchAll() as $row) {
        if (array_key_exists((string)$row['pref_key'], $defaults)) $defaults[(string)$row['pref_key']] = (string)($row['pref_value'] ?? '');
    }
    if (!preg_match('/^#[0-9a-f]{6}$/i', $defaults['accent'])) $defaults['accent'] = '#6558e8';
    if (!in_array($defaults['theme'], ['light','dark','auto','image'], true)) $defaults['theme'] = 'auto';
    if (!in_array($defaults['language'], ['uk','ru','en'], true)) $defaults['language'] = 'uk';
    if (!in_array($defaults['background_size'], ['cover','contain','repeat'], true)) $defaults['background_size'] = 'cover';
    if (!in_array($defaults['background_position'], ['center center','center top','center bottom','left center','right center'], true)) $defaults['background_position'] = 'center center';
    $defaults['background_overlay'] = (string)max(0, min(0.85, (float)$defaults['background_overlay']));
    return $defaults;
}

function save_user_preference(int $userId, string $key, ?string $value): void {
    if ($userId < 1 || !preg_match('/^(theme|accent|language|background_path|background_size|background_position|background_overlay|background_attribution)$/', $key)) {
        throw new InvalidArgumentException('Invalid preference.');
    }
    ensure_user_preferences_schema();
    db()->prepare('INSERT INTO user_preferences(user_id,pref_key,pref_value) VALUES(?,?,?) ON DUPLICATE KEY UPDATE pref_value=VALUES(pref_value)')->execute([$userId,$key,$value]);
}

/** Remove an uploaded background only when no saved Live launch still uses it. */
function remove_background_file_if_unused(string $relativePath): void {
    if (!preg_match('~^public/uploads/(?:backgrounds/)?[a-f0-9]{32,36}\.(?:jpg|jpeg|png|webp|gif)$~i', $relativePath)) return;
    $absolutePath = dirname(__DIR__) . '/' . $relativePath;
    if (!is_file($absolutePath)) return;

    try {
        $tableCheck = db()->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='live_sessions'");
        $tableCheck->execute();
        if ((int)$tableCheck->fetchColumn() > 0) {
            $sessions = db()->query("SELECT appearance_json FROM live_sessions WHERE appearance_json IS NOT NULL AND appearance_json <> ''");
            while (($raw = $sessions->fetchColumn()) !== false) {
                $appearance = json_decode((string)$raw, true);
                if (is_array($appearance) && (string)($appearance['background_path'] ?? '') === $relativePath) {
                    return; // Keep the immutable asset referenced by a previous Live launch.
                }
            }
        }
    } catch (Throwable $e) {
        // If the reference check cannot be completed, preserve the file rather than
        // breaking an already-created Live session.
        return;
    }
    @unlink($absolutePath);
}

/** Accept a direct HTTPS image URL without fetching it server-side. */
function is_safe_remote_image_url(string $value): bool {
    $parts = parse_url(trim($value));
    if (!is_array($parts)
        || strtolower((string)($parts['scheme'] ?? '')) !== 'https'
        || empty($parts['host'])
        || (isset($parts['port']) && (int)$parts['port'] !== 443)
        || isset($parts['user']) || isset($parts['pass'])
        || !empty($parts['fragment'])) {
        return false;
    }
    $host = strtolower(rtrim((string)$parts['host'], '.'));
    if ($host === 'localhost' || str_ends_with($host, '.localhost')
        || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) return false;
    // Literal private/reserved IP addresses are never valid background hosts.
    $ipHost = trim($host, '[]');
    if (filter_var($ipHost, FILTER_VALIDATE_IP)
        && !filter_var($ipHost, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return false;
    return true;
}

/** Wikimedia results must still be direct upload.wikimedia.org media files. */
function is_safe_wikimedia_image_url(string $value): bool {
    if (!is_safe_remote_image_url($value)) return false;
    $parts = parse_url(trim($value));
    if (strtolower((string)($parts['host'] ?? '')) !== 'upload.wikimedia.org') return false;
    return (bool)preg_match('~\.(?:jpe?g|png|webp|gif|svg|avif|tiff?)$~i', (string)($parts['path'] ?? ''));
}

/** Resolve the appearance snapshot attached to one Live launch, not the host's changing profile. */
function live_session_preferences(array $session): array {
    $preferences = user_preferences(null);
    $raw = (string)($session['appearance_json'] ?? '');
    // Sessions created before appearance snapshots existed inherit the creator's
    // current preferences instead of silently falling back to the default theme.
    if ($raw === '') {
        $creatorId = (int)($session['creator_id'] ?? 0);
        return $creatorId > 0 ? user_preferences(['id' => $creatorId]) : $preferences;
    }
    $appearance = json_decode($raw, true);
    if (!is_array($appearance)) {
        $creatorId = (int)($session['creator_id'] ?? 0);
        return $creatorId > 0 ? user_preferences(['id' => $creatorId]) : $preferences;
    }

    $theme = (string)($appearance['theme'] ?? 'auto');
    if (!in_array($theme, ['light','dark','auto','image'], true)) $theme = 'auto';
    $path = trim((string)($appearance['background_path'] ?? ''));
    $validPath = false;
    if ($path !== '') {
        if (is_safe_remote_image_url($path)) {
            $validPath = true;
        } elseif (preg_match('~^public/uploads/(?:backgrounds/)?[a-f0-9]{32,36}\.(?:jpg|jpeg|png|webp|gif)$~i', $path)) {
            $validPath = is_file(dirname(__DIR__) . '/' . $path);
        }
    }
    if ($theme === 'image' && !$validPath) $theme = 'auto';
    $size = (string)($appearance['background_size'] ?? 'cover');
    if (!in_array($size, ['cover','contain','repeat'], true)) $size = 'cover';
    $position = (string)($appearance['background_position'] ?? 'center center');
    $allowedPositions = ['center center','center top','center bottom','left center','right center'];
    if (!in_array($position, $allowedPositions, true)) $position = 'center center';
    $overlay = max(0, min(0.85, (float)($appearance['background_overlay'] ?? 0.32)));
    $attribution = (string)($appearance['background_attribution'] ?? '');

    return array_merge($preferences, [
        'theme' => $theme,
        'background_path' => $validPath ? $path : '',
        'background_size' => $size,
        'background_position' => $position,
        'background_overlay' => (string)$overlay,
        'background_attribution' => $attribution,
    ]);
}

function view(string $file, array $data=[]): void {
    $data['me'] = $data['me'] ?? me();
    $data['preferences'] = $data['preferences'] ?? user_preferences($data['me']);
    extract($data, EXTR_SKIP);
    require dirname(__DIR__).'/views/layout/header.php';
    require dirname(__DIR__).'/views/'.$file.'.php';
    require dirname(__DIR__).'/views/layout/footer.php';
}
class QuizSpaceUploadException extends RuntimeException {}

/** Log a compact diagnostic record without request bodies, passwords, tokens or user content. */
function quizspace_log_failure(string $operation, Throwable $error, array $context = []): void {
    $sqlInfo = $error instanceof PDOException ? (array)($error->errorInfo ?? []) : [];
    $record = [
        'time' => date('c'),
        'operation' => $operation,
        'http_status' => (int)http_response_code(),
        'stage' => (string)($context['stage'] ?? 'unknown'),
        'task_id' => isset($context['task_id']) ? (int)$context['task_id'] : null,
        'user_id' => (int)($_SESSION['user_id'] ?? 0),
        'exception' => get_class($error),
        'php_error_code' => $error instanceof ErrorException ? $error->getSeverity() : (int)$error->getCode(),
        'sqlstate' => $error instanceof PDOException ? (string)($sqlInfo[0] ?? $error->getCode()) : null,
        'driver_error_code' => $error instanceof PDOException && isset($sqlInfo[1]) ? (int)$sqlInfo[1] : null,
    ];
    error_log('[QuizSpace diagnostic] '.json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

/** Store an already validated upload for a later form submit in this user session.
 * This lets dynamically generated image fields upload immediately without waiting
 * for a large editor form to submit the raw file again.
 */
function store_pending_image_upload(string $relativePath, int $userId): string {
    if ($userId < 1 || !preg_match('~^public/uploads/(?:backgrounds/)?[a-f0-9]{32,36}\.(?:jpg|jpeg|png|webp|gif)$~i', $relativePath)) {
        throw new QuizSpaceUploadException('Не вдалося зареєструвати завантажене зображення.');
    }
    $bucket = $_SESSION['qs_pending_image_uploads'] ?? [];
    if (!is_array($bucket)) $bucket = [];
    $now = time();
    foreach ($bucket as $oldToken => $entry) {
        if (!is_array($entry) || (int)($entry['expires_at'] ?? 0) < $now) {
            $oldPath = is_array($entry) ? (string)($entry['path'] ?? '') : '';
            if ($oldPath !== '' && preg_match('~^public/uploads/(?:backgrounds/)?[a-f0-9]{32,36}\.(?:jpg|jpeg|png|webp|gif)$~i', $oldPath)) @unlink(dirname(__DIR__).'/'.$oldPath);
            unset($bucket[$oldToken]);
        }
    }
    if (count($bucket) >= 80) throw new QuizSpaceUploadException('Забагато незастосованих завантажень. Збережіть або оновіть сторінку й повторіть спробу.');
    try { $token = bin2hex(random_bytes(24)); }
    catch (Throwable $e) { throw new QuizSpaceUploadException('Не вдалося створити токен завантаження.'); }
    $bucket[$token] = ['path'=>$relativePath, 'user_id'=>$userId, 'expires_at'=>$now + 7200];
    $_SESSION['qs_pending_image_uploads'] = $bucket;
    return $token;
}

/** Consume a one-shot upload token submitted alongside the existing image field. */
function consume_pending_image_upload(string $field): ?string {
    $tokens = $_POST['qs_uploaded_images'] ?? null;
    $tokenKey = bin2hex($field);
    // Keep PHP's bracket parser from truncating dynamic names such as front_image[2].
    // Accept the historical literal key as a fallback for any pending legacy form.
    $token = is_array($tokens) ? trim((string)($tokens[$tokenKey] ?? $tokens[$field] ?? '')) : '';
    if ($token === '' || !preg_match('/^[a-f0-9]{48}$/i', $token)) return null;
    $bucket = $_SESSION['qs_pending_image_uploads'] ?? [];
    if (!is_array($bucket) || !isset($bucket[$token]) || !is_array($bucket[$token])) return null;
    $entry = $bucket[$token];
    unset($bucket[$token]);
    $_SESSION['qs_pending_image_uploads'] = $bucket;
    $userId = (int)($_SESSION['user_id'] ?? 0);
    $path = (string)($entry['path'] ?? '');
    if ($userId < 1 || (int)($entry['user_id'] ?? 0) !== $userId || (int)($entry['expires_at'] ?? 0) < time()) return null;
    if (!preg_match('~^public/uploads/(?:backgrounds/)?[a-f0-9]{32,36}\.(?:jpg|jpeg|png|webp|gif)$~i', $path)) return null;
    $absolute = dirname(__DIR__).'/'.$path;
    return is_file($absolute) ? $path : null;
}

/** Optional play time for a card/pair set, in seconds. NULL keeps the automatic time. */
function save_memory_set_time(int $setId): void {
    if ($setId < 1 || !array_key_exists('time_limit_seconds', $_POST)) return;
    ensure_app_column('memory_sets', 'time_limit_seconds', 'INT UNSIGNED NULL DEFAULT NULL');
    $raw = trim((string)$_POST['time_limit_seconds']);
    $value = $raw === '' ? null : max(30, min(600, (int)$raw));
    db()->prepare('UPDATE memory_sets SET time_limit_seconds=? WHERE id=?')->execute([$value, $setId]);
}

function upload_image(string $field): ?string {
    if (!isset($_FILES[$field]) || !is_array($_FILES[$field])) {
        $contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
        $contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
        if (str_contains($contentType, 'multipart/form-data') && $contentLength > 0
            && filter_var(ini_get('file_uploads'), FILTER_VALIDATE_BOOLEAN) === false) {
            throw new QuizSpaceUploadException('На хостингу вимкнено PHP file_uploads. Увімкніть завантаження файлів у налаштуваннях PHP.');
        }
        $pendingPath = consume_pending_image_upload($field);
        if ($pendingPath !== null) return $pendingPath;
        // With multipart/form-data PHP empties both $_POST and $_FILES when
        // CONTENT_LENGTH exceeds post_max_size. Do not silently save a form
        // without the image the user selected.
        $contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
        $contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
        $rawLimit = trim((string)ini_get('post_max_size'));
        $unit = strtolower(substr($rawLimit, -1));
        $limitBytes = (float)$rawLimit;
        if ($unit === 'g' || $unit === 'm' || $unit === 'k') $limitBytes *= 1024;
        if ($unit === 'g' || $unit === 'm') $limitBytes *= 1024;
        if ($unit === 'g') $limitBytes *= 1024;
        if (str_contains($contentType, 'multipart/form-data') && $contentLength > 0 && $limitBytes > 0 && $contentLength > $limitBytes) {
            throw new QuizSpaceUploadException('Зображення та форма перевищують post_max_size на хостингу ('.($rawLimit ?: 'невідомо').'). Стисніть зображення або збільште ліміт у PHP.');
        }
        return null;
    }
    $file = $_FILES[$field];
    $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_NO_FILE || trim((string)($file['name'] ?? '')) === '') {
        $pendingPath = consume_pending_image_upload($field);
        return $pendingPath;
    }
    if ($error !== UPLOAD_ERR_OK) {
        $messages = [
            UPLOAD_ERR_INI_SIZE => 'файл превышает upload_max_filesize на хостинге',
            UPLOAD_ERR_FORM_SIZE => 'файл превышает допустимый размер формы',
            UPLOAD_ERR_PARTIAL => 'файл загружен не полностью',
            UPLOAD_ERR_NO_TMP_DIR => 'на сервере отсутствует временная папка загрузок',
            UPLOAD_ERR_CANT_WRITE => 'сервер не смог записать временный файл',
            UPLOAD_ERR_EXTENSION => 'загрузка остановлена расширением PHP',
        ];
        throw new QuizSpaceUploadException('Не вдалося завантажити зображення: '.($messages[$error] ?? 'неизвестная ошибка загрузки').'.');
    }
    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) throw new QuizSpaceUploadException('Не вдалося завантажити зображення: тимчасовий файл не пройшов перевірку сервера.');
    $size = (int)($file['size'] ?? 0);
    if ($size < 1 || $size > 8 * 1024 * 1024) throw new QuizSpaceUploadException('Размер изображения должен быть от 1 байта до 8 МБ.');
    $imageInfo = @getimagesize($tmp);
    if (!is_array($imageInfo) || empty($imageInfo['mime']) || empty($imageInfo[0]) || empty($imageInfo[1])) {
        throw new QuizSpaceUploadException('Загруженный файл не является корректным изображением.');
    }
    if ((int)$imageInfo[0] > 12000 || (int)$imageInfo[1] > 12000 || ((int)$imageInfo[0] * (int)$imageInfo[1]) > 50000000) {
        throw new QuizSpaceUploadException('Размеры изображения слишком большие (максимум 12 000 px и 50 Мп).');
    }
    $mime = strtolower((string)$imageInfo['mime']);
    $aliases = [
        'image/jpeg'=>['image/jpeg','image/pjpeg','image/jpg'],
        'image/png'=>['image/png','image/x-png'],
        'image/webp'=>['image/webp'],
        'image/gif'=>['image/gif'],
    ];
    $extensions = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif'];
    if (!isset($extensions[$mime])) throw new QuizSpaceUploadException('Разрешены только JPG, JPEG, PNG, WEBP и GIF.');
    if (function_exists('finfo_open')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detected = strtolower((string)$finfo->file($tmp));
        if ($detected !== '' && !in_array($detected, $aliases[$mime], true)) {
            throw new QuizSpaceUploadException('Тип загруженного файла не прошёл проверку MIME.');
        }
    }
    $uploadRoot = dirname(__DIR__).'/public/uploads';
    $backgroundDir = $uploadRoot.'/backgrounds';
    if (!is_dir($uploadRoot) && !@mkdir($uploadRoot, 0775, true) && !is_dir($uploadRoot)) {
        throw new QuizSpaceUploadException('Не вдалося створити каталог public/uploads. Перевірте структуру проєкту та права хостингу.');
    }
    // Some shared-hosting configurations make the root upload folder read-only
    // while allowing writes to a pre-created subfolder. Try both existing app
    // upload locations, but never write outside public/uploads.
    $candidates = [$uploadRoot, $backgroundDir];
    try { $name = bin2hex(random_bytes(16)).'.'.$extensions[$mime]; }
    catch (Throwable $e) { throw new QuizSpaceUploadException('Не вдалося створити безпечне ім’я файлу.'); }
    $savedPath = null;
    $lastMoveError = '';
    foreach ($candidates as $candidate) {
        if (!is_dir($candidate) && $candidate === $backgroundDir) @mkdir($candidate, 0775, true);
        if (!is_dir($candidate)) continue;
        // Do not rely on is_writable() alone: shared hosts may report a folder
        // writable while move_uploaded_file() is denied by their filesystem rules.
        $candidateFile = $candidate.'/'.$name;
        if (@move_uploaded_file($tmp, $candidateFile) || (is_uploaded_file($tmp) && @copy($tmp, $candidateFile))) {
            @chmod($candidateFile, 0644);
            $relativeDirectory = $candidate === $backgroundDir ? 'public/uploads/backgrounds/' : 'public/uploads/';
            $savedPath = $relativeDirectory.$name;
            break;
        }
        $lastMoveError = $candidate;
    }
    if ($savedPath === null) {
        throw new QuizSpaceUploadException('Хостинг не зміг записати зображення ані в public/uploads, ані в public/uploads/backgrounds. Перевірте права цих каталогів, вільне місце та обмеження open_basedir.');
    }
    return $savedPath;
}

function upload_audio(string $field): ?string {
    if (empty($_FILES[$field]['name']) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) return null;
    if ($_FILES[$field]['size'] > 15*1024*1024) throw new RuntimeException('Аудіофайл завеликий (максимум 15 МБ).');
    $mime=function_exists('finfo_open')?(new finfo(FILEINFO_MIME_TYPE))->file($_FILES[$field]['tmp_name']):'';
    $allowed=['audio/mpeg'=>'mp3','audio/mp3'=>'mp3','audio/wav'=>'wav','audio/x-wav'=>'wav','audio/ogg'=>'ogg','audio/webm'=>'webm','audio/mp4'=>'m4a','audio/x-m4a'=>'m4a'];
    if(!isset($allowed[$mime])) throw new RuntimeException('Дозволені формати: MP3, WAV, OGG, WEBM і M4A.');
    $dir=dirname(__DIR__).'/public/uploads';
    if(!is_dir($dir)&&!@mkdir($dir,0775,true)&&!is_dir($dir))throw new RuntimeException('Не вдалося створити каталог public/uploads.');
    if(!is_writable($dir))throw new RuntimeException('Каталог public/uploads недоступний для запису.');
    $name=bin2hex(random_bytes(12)).'.'.$allowed[$mime];
    if(!move_uploaded_file($_FILES[$field]['tmp_name'],$dir.'/'.$name))throw new RuntimeException('Не вдалося зберегти аудіофайл.');
    return 'public/uploads/'.$name;
}

/** Add audio-path columns used by the named Flashcard Quiz mode on older databases. */
function ensure_flashcard_audio_schema(): void {
    static $done = false;
    if ($done) return;
    // Older installations may still have the legacy course-wide flashcards table.
    // Add the named-quiz link and media fields without replacing or deleting any rows.
    ensure_app_column('flashcards', 'quiz_id', 'INT UNSIGNED NULL DEFAULT NULL');
    ensure_app_column('flashcards', 'front_image_path', 'VARCHAR(500) NULL');
    ensure_app_column('flashcards', 'back_image_path', 'VARCHAR(500) NULL');
    ensure_app_column('flashcards', 'front_audio_path', 'VARCHAR(500) NULL');
    ensure_app_column('flashcards', 'back_audio_path', 'VARCHAR(500) NULL');

    $index = db()->prepare('SHOW INDEX FROM flashcards WHERE Key_name=?');
    $index->execute(['idx_flashcards_quiz']);
    if (!$index->fetch()) {
        try {
            db()->exec('ALTER TABLE flashcards ADD INDEX idx_flashcards_quiz (quiz_id, id)');
        } catch (PDOException $e) {
            $index->execute(['idx_flashcards_quiz']);
            if (!$index->fetch()) throw $e;
        }
    }
    $done = true;
}

function ensure_memory_game_mode_column(): void {
    static $done = false;
    if ($done) return;

    // Keep the old memory_sets table and rows; add optional capabilities in place.
    ensure_app_column('memory_sets', 'game_mode', "VARCHAR(20) NOT NULL DEFAULT 'flip'");
    ensure_app_column('memory_sets', 'shuffle_cards', 'TINYINT(1) NOT NULL DEFAULT 0');
    db()->exec("UPDATE memory_sets SET game_mode='flip' WHERE game_mode IS NULL OR game_mode=''");
    $done = true;
}

/** Create the additive storage for the letter-scramble exercise. */
function ensure_letter_builder_schema(): void {
    static $done = false;
    if ($done) return;
    db()->exec("CREATE TABLE IF NOT EXISTS letter_builder_items (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        quiz_id INT UNSIGNED NOT NULL,
        prompt TEXT NULL,
        correct_answer TEXT NOT NULL,
        image_path VARCHAR(500) NULL,
        sort_order INT NOT NULL DEFAULT 0,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_letter_builder_quiz (quiz_id, sort_order, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $done = true;
}

function ensure_free_assignment_columns(): void {
    static $done = false;
    if ($done) return;

    $pdo = db();
    $check = $pdo->prepare(
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='free_assignments' AND COLUMN_NAME=?"
    );
    $columns = [
        'answer_mode' => "VARCHAR(20) NOT NULL DEFAULT 'text'",
        'code_language' => "VARCHAR(20) NOT NULL DEFAULT 'python'",
        'starter_code' => "MEDIUMTEXT NULL",
        // Keep programming/free as an additive subtype. The legacy assignments.content_type
        // column remains 'free' so existing production ENUMs and foreign-key layouts keep working.
        'assignment_kind' => "VARCHAR(20) NOT NULL DEFAULT 'free'",
    ];
    $assignmentKindWasAdded = false;
    foreach ($columns as $name => $definition) {
        $check->execute([$name]);
        if (!(int)$check->fetchColumn()) {
            try {
                $pdo->exec("ALTER TABLE free_assignments ADD COLUMN {$name} {$definition}");
                if ($name === 'assignment_kind') $assignmentKindWasAdded = true;
            } catch (PDOException $e) {
                $check->execute([$name]);
                if (!(int)$check->fetchColumn()) throw $e;
                if ($name === 'assignment_kind') $assignmentKindWasAdded = true;
            }
        }
    }
    // Existing Code Lab tasks were stored as free assignments with answer_mode=code.
    // Preserve their semantics once, when the new explicit assignment_kind column is introduced.
    if ($assignmentKindWasAdded) $pdo->exec("UPDATE free_assignments SET assignment_kind='programming' WHERE answer_mode='code'");
    $done = true;
}

/** Normalize quiz text so visually identical prompts cannot appear twice. */
function quiz_text_key(string $value): string {
    // Normalize visually equivalent Unicode text before duplicate checks and answer matching.
    if (class_exists('Normalizer')) {
        $normalized = Normalizer::normalize($value, Normalizer::FORM_KC);
        if (is_string($normalized)) $value = $normalized;
    }
    // Strip invisible formatting characters, standardize non-breaking spaces and collapse whitespace.
    $value = preg_replace('/[\p{Cf}\x{00AD}]/u', '', $value) ?? $value;
    $value = str_replace(["\xC2\xA0", "\xE2\x80\xAF"], ' ', $value);
    $value = preg_replace('/[\p{Z}\s]+/u', ' ', $value) ?? $value;
    $value = trim($value);
    return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
}

/**
 * Normalize letter-builder submissions. If the saved answer is Latin-only,
 * map common visually identical Cyrillic glyphs in the player's input to
 * their Latin counterparts (e.g. Cyrillic а/р/е in a visually correct "apple").
 * Cyrillic answers are left untouched, so Ukrainian/Russian words keep their
 * normal alphabet and are not transliterated.
 */
function quiz_letters_answer_key(string $value, string $reference = ''): string {
    $key = quiz_text_key($value);
    $referenceKey = quiz_text_key($reference);
    if ($referenceKey !== '' && preg_match('/\p{Latin}/u', $referenceKey) && !preg_match('/\p{Cyrillic}/u', $referenceKey)) {
        $key = strtr($key, [
            'а' => 'a', 'в' => 'b', 'е' => 'e', 'к' => 'k', 'м' => 'm',
            'н' => 'h', 'о' => 'o', 'р' => 'p', 'с' => 'c', 'т' => 't',
            'у' => 'y', 'х' => 'x', 'і' => 'i', 'ӏ' => 'l',
        ]);
    }
    return $key;
}

/** Add a missing application column without changing or deleting existing data. */
function ensure_app_column(string $table, string $column, string $definition): void {
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table) || !preg_match('/^[a-zA-Z0-9_]+$/', $column)) {
        throw new InvalidArgumentException('Invalid schema identifier.');
    }
    $pdo = db();
    $check = $pdo->query("SHOW COLUMNS FROM `{$table}` LIKE " . $pdo->quote($column));
    if ($check && $check->fetch()) return;
    try {
        $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
    } catch (PDOException $e) {
        // A parallel request may have added the column after our initial check.
        $verify = $pdo->query("SHOW COLUMNS FROM `{$table}` LIKE " . $pdo->quote($column));
        if (!$verify || !$verify->fetch()) throw $e;
    }
}

/** Ensure the Q&A tables match every column actually consumed by current routes. */
/** Ensure additive interaction_settings_json columns exist without altering existing rows. */
function ensure_interaction_settings_schema(): void {
    static $done = false;
    if ($done) return;
    foreach (['quizzes', 'memory_sets', 'matching_sets', 'live_quizzes'] as $table) {
        ensure_app_column($table, 'interaction_settings_json', 'MEDIUMTEXT NULL');
    }
    $done = true;
}

/** Default interaction capabilities per mini-game type. */
function qs_default_interaction_settings(string $gameType = 'normal'): array {
    $defaults = [
        'allow_move' => true,
        'allow_reorder' => in_array($gameType, ['letters', 'sentence', 'memory', 'live'], true),
        'allow_swap' => in_array($gameType, ['letters', 'sentence', 'fill', 'matching', 'memory', 'live'], true),
        'allow_cross_zone' => in_array($gameType, ['letters', 'sentence', 'fill', 'matching', 'memory', 'live'], true),
        'allow_return' => in_array($gameType, ['letters', 'sentence', 'fill', 'matching', 'memory', 'live'], true),
        'restrict_area' => true,
        'shuffle_on_start' => in_array($gameType, ['letters', 'sentence', 'matching', 'pairs', 'live'], true),
        'shuffle_renumber' => false,
    ];
    return $defaults;
}

/** Merge saved JSON interaction settings with game-type defaults. */
function qs_parse_interaction_settings(?string $json, string $gameType = 'normal'): array {
    $defaults = qs_default_interaction_settings($gameType);
    if (!is_string($json) || trim($json) === '') return $defaults;
    $decoded = json_decode($json, true);
    if (!is_array($decoded)) return $defaults;
    foreach ($defaults as $key => $defaultValue) {
        if (array_key_exists($key, $decoded)) {
            $defaults[$key] = (bool)$decoded[$key];
        }
    }
    return $defaults;
}

/** Extract interaction settings submitted by an editor form. */
function qs_extract_interaction_settings_from_post(array $post, string $gameType = 'normal'): array {
    $defaults = qs_default_interaction_settings($gameType);
    $raw = $post['interaction_settings'] ?? null;
    if (!is_array($raw)) return $defaults;
    $present = !empty($post['interaction_settings_present']);
    $out = [];
    foreach ($defaults as $key => $defaultValue) {
        if ($present) {
            $out[$key] = !empty($raw[$key]);
        } else {
            $out[$key] = array_key_exists($key, $raw) ? !empty($raw[$key]) : $defaultValue;
        }
    }
    if ($gameType === 'memory' && !empty($post['shuffle_cards'])) {
        $out['shuffle_on_start'] = true;
        $out['shuffle_renumber'] = true;
    }
    return $out;
}

/** Read interaction settings from a database row (quizzes, memory_sets, matching_sets, live_quizzes). */
function qs_interaction_settings_for_row(?array $row, string $gameType = 'normal'): array {
    $settings = qs_parse_interaction_settings($row['interaction_settings_json'] ?? null, $gameType);
    if ($gameType === 'memory' && !empty($row['shuffle_cards'])) {
        $settings['shuffle_on_start'] = true;
        $settings['shuffle_renumber'] = true;
    }
    return $settings;
}

/** Match single-blank or multi-blank fill-in-the-blank answers cleanly. */
function quiz_fill_answers_match(string $given, string $correct): bool {
    $normGiven = quiz_text_key($given);
    $normCorrect = quiz_text_key($correct);
    if ($normGiven === '' || $normCorrect === '') return false;
    if (hash_equals($normCorrect, $normGiven)) return true;

    $splitParts = static function(string $text): array {
        if (str_contains($text, '|')) {
            $parts = explode('|', $text);
        } elseif (str_contains($text, ';')) {
            $parts = explode(';', $text);
        } elseif (str_contains($text, ',')) {
            $parts = explode(',', $text);
        } else {
            return [quiz_text_key($text)];
        }
        return array_values(array_map('quiz_text_key', $parts));
    };

    $givenParts = $splitParts($given);
    $correctParts = $splitParts($correct);
    if (count($givenParts) > 1 && count($givenParts) === count($correctParts)) {
        foreach ($correctParts as $idx => $expectedPart) {
            if ($expectedPart === '' || !hash_equals($expectedPart, $givenParts[$idx] ?? '')) {
                return false;
            }
        }
        return true;
    }
    return false;
}

function ensure_qa_question_limit_column(): void {
    static $done = false;
    if ($done) return;

    // Q&A settings were introduced in separate releases; add both settings together.
    ensure_app_column('quizzes', 'qa_option_count', 'TINYINT UNSIGNED NOT NULL DEFAULT 4');
    ensure_app_column('quizzes', 'qa_question_limit', 'INT UNSIGNED NOT NULL DEFAULT 0');

    // Course question-bank rows may have been created before Q&A quizzes were added.
    // NULL keeps those legacy course-wide bank rows intact and unrelated to a quiz.
    ensure_app_column('bank_questions', 'quiz_id', 'INT UNSIGNED NULL DEFAULT NULL');

    // A lookup index is useful for quiz editor, attempts and Arcade. Never add it twice.
    $index = db()->prepare("SHOW INDEX FROM bank_questions WHERE Key_name=?");
    $index->execute(['idx_bank_questions_quiz_id']);
    if (!$index->fetch()) {
        try {
            db()->exec('ALTER TABLE bank_questions ADD INDEX idx_bank_questions_quiz_id (quiz_id, id)');
        } catch (PDOException $e) {
            $index->execute(['idx_bank_questions_quiz_id']);
            if (!$index->fetch()) throw $e;
        }
    }
    $done = true;
}


/** Add the optional image reference to ordinary quiz answer options. */
function ensure_quiz_answer_image_column(): void {
    static $done = false;
    if ($done) return;
    ensure_app_column('quiz_answers', 'image_path', 'VARCHAR(1000) NULL DEFAULT NULL');
    $done = true;
}

/** Add the optional question field used by the current memory-card editor. */
function ensure_memory_card_question_column(): void {
    static $done = false;
    if ($done) return;
    ensure_app_column('memory_cards', 'question_text', 'TEXT NULL');
    $done = true;
}

/** Add the optional question, media, and structured-task fields used by memory cards. */
function ensure_memory_card_content_columns(): void {
    static $done = false;
    if ($done) return;
    ensure_memory_card_question_column();
    ensure_app_column('memory_cards', 'content_type', "VARCHAR(16) NOT NULL DEFAULT 'info'");
    ensure_app_column('memory_cards', 'options_json', 'MEDIUMTEXT NULL');
    ensure_app_column('memory_cards', 'correct_option_index', 'INT NULL DEFAULT NULL');
    ensure_app_column('memory_cards', 'task_type', 'VARCHAR(16) NULL DEFAULT NULL');
    ensure_app_column('memory_cards', 'task_json', 'MEDIUMTEXT NULL');
    $done = true;
}

/** Merge duplicate prompts while preserving their historical result references. */
function cleanup_qa_duplicate_prompts(int $quizId, array $preferredIds = []): int {
    if ($quizId < 1) return 0;
    $q = db()->prepare('SELECT id, question_text FROM bank_questions WHERE quiz_id=? ORDER BY id ASC');
    $q->execute([$quizId]);
    $preferred = array_fill_keys(array_map('intval', $preferredIds), true);
    $groups = [];
    foreach ($q->fetchAll() as $row) {
        $key = quiz_text_key((string)$row['question_text']);
        if ($key === '') continue;
        $groups[$key][] = (int)$row['id'];
    }

    $duplicates = [];
    foreach ($groups as $ids) {
        if (count($ids) < 2) continue;
        // Prefer a row present in the editor submission. This prevents an older hidden
        // duplicate from replacing a newly-added row when the teacher recreated a prompt.
        $preferredGroup = array_values(array_filter($ids, static fn($id) => isset($preferred[$id])));
        $canonicalId = $preferredGroup ? min($preferredGroup) : min($ids);
        foreach ($ids as $id) {
            if ($id !== $canonicalId) $duplicates[$id] = $canonicalId;
        }
    }
    if (!$duplicates) return 0;

    $move = db()->prepare('UPDATE result_answers SET bank_question_id=? WHERE bank_question_id=?');
    $delete = db()->prepare('DELETE FROM bank_questions WHERE id=? AND quiz_id=?');
    foreach ($duplicates as $duplicateId => $canonicalId) {
        // result_answers stores prompt and answer snapshots, so history remains readable.
        $move->execute([$canonicalId, $duplicateId]);
        $delete->execute([$duplicateId, $quizId]);
    }
    return count($duplicates);
}

/** Merge duplicate prompts in ordinary quizzes while preserving answer-history snapshots. */
function cleanup_normal_quiz_duplicate_prompts(int $quizId, array $preferredIds = []): int {
    if ($quizId < 1) return 0;
    $q = db()->prepare('SELECT id, question_text FROM questions WHERE quiz_id=? ORDER BY sort_order ASC, id ASC');
    $q->execute([$quizId]);
    $preferred = array_fill_keys(array_map('intval', $preferredIds), true);
    $groups = [];
    foreach ($q->fetchAll() as $row) {
        $key = quiz_text_key((string)$row['question_text']);
        if ($key === '') continue;
        $groups[$key][] = (int)$row['id'];
    }
    $duplicates = [];
    foreach ($groups as $ids) {
        if (count($ids) < 2) continue;
        $preferredGroup = array_values(array_filter($ids, static fn($id) => isset($preferred[$id])));
        $canonicalId = $preferredGroup ? min($preferredGroup) : min($ids);
        foreach ($ids as $id) if ($id !== $canonicalId) $duplicates[$id] = $canonicalId;
    }
    if (!$duplicates) return 0;
    $move = db()->prepare('UPDATE result_answers SET question_id=? WHERE question_id=?');
    $deleteAnswers = db()->prepare('DELETE FROM quiz_answers WHERE question_id=?');
    $deleteQuestion = db()->prepare('DELETE FROM questions WHERE id=? AND quiz_id=?');
    foreach ($duplicates as $duplicateId => $canonicalId) {
        // Keep each historical result's prompt and answer text; only re-link its source row.
        $move->execute([$canonicalId, $duplicateId]);
        $deleteAnswers->execute([$duplicateId]);
        $deleteQuestion->execute([$duplicateId, $quizId]);
    }
    return count($duplicates);
}

/** Remove questions omitted from the editor while keeping historical result snapshots. */
function remove_qa_questions_not_kept(int $quizId, array $keepIds): void {
    $keep = array_values(array_unique(array_filter(array_map('intval', $keepIds), static fn($id) => $id > 0)));
    if ($keep) {
        $marks = implode(',', array_fill(0, count($keep), '?'));
        $unlink = db()->prepare("UPDATE result_answers ra JOIN bank_questions bq ON bq.id=ra.bank_question_id SET ra.bank_question_id=NULL WHERE bq.quiz_id=? AND bq.id NOT IN ($marks)");
        $unlink->execute(array_merge([$quizId], $keep));
        db()->prepare("DELETE FROM bank_questions WHERE quiz_id=? AND id NOT IN ($marks)")->execute(array_merge([$quizId], $keep));
        return;
    }
    db()->prepare('UPDATE result_answers ra JOIN bank_questions bq ON bq.id=ra.bank_question_id SET ra.bank_question_id=NULL WHERE bq.quiz_id=?')->execute([$quizId]);
    db()->prepare('DELETE FROM bank_questions WHERE quiz_id=?')->execute([$quizId]);
}

/** Multiplayer Arcade game themes that use existing standard and Question → Answer quizzes. */
function arcade_template_catalog(): array {
    return [
        'race' => [
            'title' => 'Перегони', 'emoji' => '🏎️',
            'description' => 'Усі учасники курсу виїжджають на спільну кільцеву трасу. Під час одиночного старту з’являється віртуальний суперник.',
            'mechanic' => 'Швидка правильна відповідь прискорює автомобіль, а помилка зменшує швидкість.'
        ],
        'tug' => [
            'title' => 'Перетягування каната', 'emoji' => '🪢',
            'description' => 'Команди автоматично формуються з усіх гравців, які приєдналися до гри.',
            'mechanic' => 'Кожна швидка правильна відповідь перетягує канат на бік вашої команди.'
        ],
        'rocket' => [
            'title' => 'Космічний запуск', 'emoji' => '🚀',
            'description' => 'Кожен учасник запускає власну ракету та змагається за висоту польоту.',
            'mechanic' => 'Швидкі правильні відповіді надають ракеті більшої тяги.'
        ],
        'tower' => [
            'title' => 'Вежа знань', 'emoji' => '🏗️',
            'description' => 'Кожен учасник будує власну вежу. Правильні відповіді додають нові поверхи.',
            'mechanic' => 'За швидку відповідь нараховується більше будівельних балів.'
        ],
        'treasure' => [
            'title' => 'Полювання за скарбами', 'emoji' => '🗺️',
            'description' => 'Усі гравці досліджують острів і рухаються до скарбу власним маршрутом.',
            'mechanic' => 'Швидка правильна відповідь просуває вас далі картою.'
        ],
        'mole' => [
            'title' => 'Влуч у крота', 'emoji' => '🐹',
            'description' => 'Кумедні звірята визирають із випадкових нірок. Учитель сам обирає момент переходу до наступного запитання.',
            'mechanic' => 'Тваринки з’являються хвилями у випадкових нірках. Після відповідей або завершення часу запитання залишається на екрані до команди вчителя.'
        ],
        'bird' => [
            'title' => 'Політ пташки', 'emoji' => '🐦',
            'description' => 'Проведіть пташку крізь труби та перешкоди, відповідаючи на навчальні запитання під час польоту.',
            'mechanic' => 'Правильна відповідь просуває пташку вперед. Помилка забирає одне життя; після трьох помилок політ завершується.'
        ],
    ];
}



/** Create Arcade tables and apply additive guest-identity migrations to the Arcade player table. */
function ensure_arcade_match_schema(): void {
    static $done = false;
    if ($done) return;
    $pdo = db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS arcade_matches (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        match_code VARCHAR(8) NOT NULL,
        course_id INT NOT NULL,
        quiz_id INT NOT NULL,
        template_key VARCHAR(30) NOT NULL,
        quiz_type VARCHAR(30) NOT NULL DEFAULT 'normal',
        created_by INT NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'waiting',
        questions_json MEDIUMTEXT NOT NULL,
        current_index INT NOT NULL DEFAULT 0,
        round_started_at DATETIME(3) NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_arcade_match_code (match_code),
        KEY idx_arcade_match_course (course_id, status),
        KEY idx_arcade_match_creator (created_by, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS arcade_match_players (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        match_id BIGINT UNSIGNED NOT NULL,
        user_id INT NULL,
        player_slot INT UNSIGNED NOT NULL,
        display_name VARCHAR(120) NOT NULL,
        avatar VARCHAR(16) NOT NULL DEFAULT '🏁',
        player_token_hash CHAR(64) NULL,
        progress INT NOT NULL DEFAULT 0,
        score INT NOT NULL DEFAULT 0,
        correct_count INT NOT NULL DEFAULT 0,
        wrong_count INT NOT NULL DEFAULT 0,
        fast_count INT NOT NULL DEFAULT 0,
        last_answer_index INT NOT NULL DEFAULT -1,
        last_is_correct TINYINT(1) NULL,
        answers_json MEDIUMTEXT NOT NULL,
        attempt_id BIGINT UNSIGNED NULL,
        joined_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_arcade_match_user (match_id, user_id),
        UNIQUE KEY uq_arcade_match_slot (match_id, player_slot),
        KEY idx_arcade_player_user (user_id, joined_at),
        KEY idx_arcade_player_match (match_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Migrate existing account-only matches without deleting players or results.
    $columnExists = static function(string $column) use ($pdo): bool {
        $q = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='arcade_match_players' AND COLUMN_NAME=?");
        $q->execute([$column]);
        return (int)$q->fetchColumn() > 0;
    };
    if (!$columnExists('avatar')) $pdo->exec("ALTER TABLE arcade_match_players ADD COLUMN avatar VARCHAR(16) NOT NULL DEFAULT '🏁' AFTER display_name");
    if (!$columnExists('player_token_hash')) $pdo->exec("ALTER TABLE arcade_match_players ADD COLUMN player_token_hash CHAR(64) NULL AFTER avatar");
    $slotTypeQ = $pdo->query("SELECT DATA_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='arcade_match_players' AND COLUMN_NAME='player_slot' LIMIT 1");
    $slotType = strtolower((string)$slotTypeQ->fetchColumn());
    if ($slotType !== '' && $slotType !== 'int' && $slotType !== 'bigint') $pdo->exec('ALTER TABLE arcade_match_players MODIFY player_slot INT UNSIGNED NOT NULL');
    if ($columnExists('user_id')) {
        $q = $pdo->query("SELECT IS_NULLABLE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='arcade_match_players' AND COLUMN_NAME='user_id' LIMIT 1");
        if (strtoupper((string)$q->fetchColumn()) !== 'YES') $pdo->exec('ALTER TABLE arcade_match_players MODIFY user_id INT NULL');
    }
    $done = true;
}

/** Resolve the guest player attached to this browser session without requiring an account. */
function arcade_session_player(int $matchId): ?array {
    $entry = $_SESSION['arcade_guest_players'][$matchId] ?? null;
    if (!is_array($entry)) return null;
    $playerId = (int)($entry['id'] ?? 0);
    $token = (string)($entry['token'] ?? '');
    if ($playerId < 1 || $token === '') return null;
    $q = db()->prepare('SELECT * FROM arcade_match_players WHERE id=? AND match_id=? AND player_token_hash=? LIMIT 1');
    $q->execute([$playerId, $matchId, hash('sha256', $token)]);
    return $q->fetch() ?: null;
}

/** Build a randomized snapshot. Every saved question row is retained by its stable database ID, even when prompt text repeats. */
function arcade_build_question_snapshot(array $quiz, string $template = ''): array {
    $quizId = (int)($quiz['id'] ?? 0);
    if ($quizId < 1) return [];
    $sourceType = (string)($quiz['quiz_type'] ?? 'normal');
    if (in_array($sourceType, ['fill', 'sentence', 'letters', 'flashcards', 'matching', 'memory'], true)) {
        $items = arcade_build_extra_snapshot($quizId, $sourceType);
        shuffle($items);
        return $items;
    }
    if (!in_array($sourceType, ['normal', 'qa', 'true_false'], true)) return [];
    $isQa = ($sourceType === 'qa');
    $pool = [];
    if ($isQa) {
        ensure_qa_question_limit_column();
        $st = db()->prepare("SELECT id,question_text,correct_answer,image_path FROM bank_questions WHERE quiz_id=? AND TRIM(COALESCE(question_text,''))<>'' AND TRIM(COALESCE(correct_answer,''))<>'' ORDER BY id");
        $st->execute([$quizId]);
        foreach ($st->fetchAll() as $row) {
            if (quiz_text_key((string)$row['question_text']) === '') continue;
            $pool[] = [
                'id' => (int)$row['id'], 'prompt' => (string)$row['question_text'],
                'image_path' => $row['image_path'] ?? null,
                'correct_answer' => trim((string)$row['correct_answer']), 'options' => []
            ];
        }
        $answerPool = [];
        $seenAnswers = [];
        foreach ($pool as $row) {
            $key = quiz_text_key($row['correct_answer']);
            if ($key !== '' && !isset($seenAnswers[$key])) { $seenAnswers[$key] = true; $answerPool[] = $row['correct_answer']; }
        }
        $wanted = max(2, min(4, (int)($quiz['qa_option_count'] ?? 4)));
        foreach ($pool as &$row) {
            $correctKey = quiz_text_key($row['correct_answer']);
            $wrong = array_values(array_filter($answerPool, static fn($answer) => quiz_text_key((string)$answer) !== $correctKey));
            shuffle($wrong);
            $options = array_merge([$row['correct_answer']], array_slice($wrong, 0, $wanted - 1));
            shuffle($options);
            $row['options'] = $options;
        }
        unset($row);
        $limit = max(0, min(100, (int)($quiz['qa_question_limit'] ?? 0)));
        if ($limit > 0 && count($pool) > $limit) { shuffle($pool); $pool = array_slice($pool, 0, $limit); }
    } else {
        $st = db()->prepare('SELECT id,question_text,image_path FROM questions WHERE quiz_id=? ORDER BY sort_order,id');
        $st->execute([$quizId]);
        foreach ($st->fetchAll() as $row) {
            if (quiz_text_key((string)$row['question_text']) === '') continue;
            $a = db()->prepare('SELECT answer_text,is_correct FROM quiz_answers WHERE question_id=? ORDER BY id');
            $a->execute([(int)$row['id']]);
            $options = []; $seenOptions = []; $correct = '';
            foreach ($a->fetchAll() as $answer) {
                $text = trim((string)$answer['answer_text']);
                $answerKey = quiz_text_key($text);
                if ($text === '' || isset($seenOptions[$answerKey])) continue;
                $seenOptions[$answerKey] = true;
                $options[] = $text;
                if ((int)$answer['is_correct'] === 1 && $correct === '') $correct = $text;
            }
            if ($correct === '' || !$options) continue;
            // The mole field has nine holes; keep a compact, readable set of up to
            // four choices while always preserving the source quiz's correct answer.
            if ($template === 'mole' && count($options) > 4) {
                $distractors = array_values(array_filter($options, static fn($value) => quiz_text_key((string)$value) !== quiz_text_key($correct)));
                shuffle($distractors);
                $options = array_merge([$correct], array_slice($distractors, 0, 3));
            }
            shuffle($options);
            $pool[] = [
                'id' => (int)$row['id'], 'prompt' => (string)$row['question_text'],
                'image_path' => $row['image_path'] ?? null,
                'correct_answer' => $correct, 'options' => $options
            ];
        }
    }
    shuffle($pool);
    return $pool;
}

/**
 * Arcade source types. Key = arcade_matches.quiz_type = source table key.
 * assignment = the content_type that assignment_allows() expects for this source.
 * Roulette (no correct answers) and pairs (identical-card boards) are deliberately absent.
 */
function arcade_source_types(): array {
    return [
        'normal' => ['label' => 'Звичайний тест', 'assignment' => 'quiz'],
        'qa' => ['label' => 'Запитання — відповідь', 'assignment' => 'quiz'],
        'true_false' => ['label' => 'Правда чи хиба', 'assignment' => 'quiz'],
        'fill' => ['label' => 'Вставити пропущене слово', 'assignment' => 'quiz'],
        'sentence' => ['label' => 'Відновлення порядку слів', 'assignment' => 'quiz'],
        'letters' => ['label' => 'Скласти слово', 'assignment' => 'quiz'],
        'flashcards' => ['label' => 'Навчальні картки', 'assignment' => 'quiz'],
        'matching' => ['label' => 'Зіставлення', 'assignment' => 'matching'],
        'memory' => ['label' => 'Закриті картки', 'assignment' => 'memory'],
    ];
}

/** Assignment content_type that assignment_allows() must check for an Arcade source type. */
function arcade_assignment_type(string $sourceType): string {
    return arcade_source_types()[$sourceType]['assignment'] ?? 'quiz';
}

/** Load one Arcade source of the given type inside a course, or null when it is not an eligible source. */
function arcade_load_source(int $courseId, string $sourceType, int $id): ?array {
    if ($id < 1) return null;
    if (in_array($sourceType, ['normal', 'qa', 'true_false', 'fill', 'sentence', 'letters', 'flashcards'], true)) {
        $q = db()->prepare("SELECT * FROM quizzes WHERE id=? AND course_id=? AND COALESCE(quiz_type,'normal')=?");
        $q->execute([$id, $courseId, $sourceType]);
        $row = $q->fetch();
        if (!$row) return null;
        $row['quiz_type'] = $sourceType;
        return $row;
    }
    if ($sourceType === 'matching') {
        $q = db()->prepare('SELECT id,course_id,title FROM matching_sets WHERE id=? AND course_id=?');
        $q->execute([$id, $courseId]);
        $row = $q->fetch();
        return $row ? $row + ['quiz_type' => 'matching'] : null;
    }
    if ($sourceType === 'memory') {
        ensure_memory_game_mode_column();
        $q = db()->prepare("SELECT id,course_id,title FROM memory_sets WHERE id=? AND course_id=? AND game_mode='flip'");
        $q->execute([$id, $courseId]);
        $row = $q->fetch();
        return $row ? $row + ['quiz_type' => 'memory'] : null;
    }
    return null;
}

/** Human title of the source behind a match. Falls back to an empty string when the source was deleted. */
function arcade_source_title(string $sourceType, int $id): string {
    $table = ['matching' => 'matching_sets', 'memory' => 'memory_sets'][$sourceType] ?? 'quizzes';
    $q = db()->prepare("SELECT title FROM {$table} WHERE id=?");
    $q->execute([$id]);
    return (string)($q->fetchColumn() ?: '');
}

/** Title for a match page: the source title, or the generic Arcade name. */
function arcade_match_title(array $match): string {
    $title = arcade_source_title((string)($match['quiz_type'] ?? 'normal'), (int)($match['quiz_id'] ?? 0));
    return $title !== '' ? $title : 'QuizSpace Arcade';
}

/** Every Arcade-eligible source in a course, grouped by type order. question_count matches the snapshot size. */
function arcade_source_catalog(int $courseId): array {
    ensure_memory_game_mode_column();
    $rows = [];
    $q = db()->prepare("SELECT q.id,q.title,COALESCE(q.quiz_type,'normal') quiz_type,
        CASE WHEN COALESCE(q.quiz_type,'normal')='normal' THEN (SELECT COUNT(*) FROM questions qq WHERE qq.quiz_id=q.id AND TRIM(COALESCE(qq.question_text,''))<>'')
             WHEN q.quiz_type='qa' THEN (SELECT COUNT(*) FROM bank_questions bq WHERE bq.quiz_id=q.id AND TRIM(bq.question_text)<>'' AND TRIM(bq.correct_answer)<>'')
             ELSE NULL END AS sql_count
        FROM quizzes q WHERE q.course_id=? AND COALESCE(q.quiz_type,'normal') IN ('normal','qa','true_false','fill','sentence','letters','flashcards') ORDER BY q.id DESC");
    $q->execute([$courseId]);
    foreach ($q->fetchAll() as $row) {
        $type = (string)$row['quiz_type'];
        $count = $row['sql_count'] !== null ? (int)$row['sql_count'] : count(arcade_build_question_snapshot(['id' => (int)$row['id'], 'quiz_type' => $type], ''));
        $rows[] = ['id' => (int)$row['id'], 'title' => (string)$row['title'], 'quiz_type' => $type, 'question_count' => $count];
    }
    $others = [
        'matching' => db()->prepare('SELECT id,title FROM matching_sets WHERE course_id=? ORDER BY id DESC'),
        'memory' => db()->prepare("SELECT id,title FROM memory_sets WHERE course_id=? AND game_mode='flip' ORDER BY id DESC"),
    ];
    foreach ($others as $type => $stmt) {
        $stmt->execute([$courseId]);
        foreach ($stmt->fetchAll() as $row) {
            $rows[] = ['id' => (int)$row['id'], 'title' => (string)$row['title'], 'quiz_type' => $type,
                'question_count' => count(arcade_build_question_snapshot(['id' => (int)$row['id'], 'quiz_type' => $type], ''))];
        }
    }
    $order = array_flip(array_keys(arcade_source_types()));
    usort($rows, static fn($a, $b) => ($order[$a['quiz_type']] <=> $order[$b['quiz_type']]) ?: ($b['id'] <=> $a['id']));
    foreach ($rows as &$row) $row['label'] = arcade_source_types()[$row['quiz_type']]['label'];
    unset($row);
    return $rows;
}

/**
 * Multiple-choice items from rows {id,prompt,image_path,correct_answer[,options][,own_options]}.
 * Distractors come from sibling correct answers unless the row supplies its own options.
 * Rows without a usable correct answer, or that end with fewer than two options, are dropped.
 */
function arcade_mc_items(array $rows): array {
    $wanted = 4; // Same cap as the mole field and the qa default.
    $answers = [];
    $seen = [];
    foreach ($rows as $row) {
        $key = quiz_text_key((string)$row['correct_answer']);
        if ($key !== '' && !isset($seen[$key])) { $seen[$key] = true; $answers[] = trim((string)$row['correct_answer']); }
    }
    $items = [];
    foreach ($rows as $row) {
        $correct = trim((string)$row['correct_answer']);
        $correctKey = quiz_text_key($correct);
        if ($correctKey === '') continue;
        $prompt = (string)$row['prompt'];
        if (quiz_text_key($prompt) === '' && empty($row['image_path'])) continue;
        $options = [$correct];
        $keys = [$correctKey => true];
        $given = is_array($row['options'] ?? null) ? $row['options'] : [];
        foreach ($given as $option) {
            $option = trim((string)$option);
            $key = quiz_text_key($option);
            if ($key === '' || isset($keys[$key])) continue;
            $keys[$key] = true;
            $options[] = $option;
        }
        if (empty($row['own_options'])) {
            $extra = array_values(array_filter($answers, static fn($answer) => !isset($keys[quiz_text_key($answer)])));
            shuffle($extra);
            foreach ($extra as $answer) {
                if (count($options) >= $wanted) break;
                $options[] = $answer;
            }
        }
        if (count($options) > $wanted) {
            $others = array_slice($options, 1);
            shuffle($others);
            $options = array_merge([$correct], array_slice($others, 0, $wanted - 1));
        }
        if (count($options) < 2) continue;
        shuffle($options);
        $items[] = [
            'id' => (int)$row['id'], 'prompt' => $prompt,
            'image_path' => $row['image_path'] ?? null,
            'correct_answer' => $correct, 'options' => $options
        ];
    }
    return $items;
}

/** Snapshot rows for fill, sentence, letters, flashcards, matching and question-bearing memory cards. */
function arcade_build_extra_snapshot(int $sourceId, string $type): array {
    $rows = [];
    if ($type === 'fill') {
        $st = db()->prepare("SELECT i.id,i.sentence_template,i.correct_answer,i.image_path,o.option_text
            FROM fill_blank_items i LEFT JOIN fill_blank_options o ON o.item_id=i.id
            WHERE i.quiz_id=? ORDER BY i.sort_order,i.id,o.sort_order,o.id");
        $st->execute([$sourceId]);
        $byItem = [];
        foreach ($st->fetchAll() as $r) {
            $id = (int)$r['id'];
            if (!isset($byItem[$id])) {
                $byItem[$id] = ['id' => $id, 'prompt' => (string)$r['sentence_template'], 'image_path' => $r['image_path'] ?? null,
                    'correct_answer' => (string)$r['correct_answer'], 'options' => []];
            }
            if ($r['option_text'] !== null && trim((string)$r['option_text']) !== '') $byItem[$id]['options'][] = (string)$r['option_text'];
        }
        $rows = array_values($byItem);
    } elseif ($type === 'sentence') {
        $st = db()->prepare('SELECT id,prompt,correct_sentence correct_answer,image_path FROM sentence_builder_items WHERE quiz_id=? ORDER BY sort_order,id');
        $st->execute([$sourceId]);
        $rows = $st->fetchAll();
    } elseif ($type === 'letters') {
        ensure_letter_builder_schema();
        $st = db()->prepare('SELECT id,prompt,correct_answer,image_path FROM letter_builder_items WHERE quiz_id=? ORDER BY sort_order,id');
        $st->execute([$sourceId]);
        $rows = $st->fetchAll();
    } elseif ($type === 'flashcards') {
        $st = db()->prepare('SELECT id,front_text prompt,back_text correct_answer,front_image_path image_path FROM flashcards WHERE quiz_id=? ORDER BY id');
        $st->execute([$sourceId]);
        $rows = $st->fetchAll();
    } elseif ($type === 'matching') {
        $st = db()->prepare('SELECT id,prompt,answer correct_answer,prompt_image_path image_path FROM matching_pairs WHERE set_id=? ORDER BY id');
        $st->execute([$sourceId]);
        $rows = $st->fetchAll();
    } elseif ($type === 'memory') {
        ensure_memory_card_content_columns();
        $st = db()->prepare("SELECT id,question_text prompt,image_path,options_json,correct_option_index FROM memory_cards
            WHERE set_id=? AND content_type='question' ORDER BY card_number");
        $st->execute([$sourceId]);
        foreach ($st->fetchAll() as $r) {
            $options = json_decode((string)($r['options_json'] ?? '[]'), true);
            if (!is_array($options)) continue;
            $clean = [];
            foreach ($options as $option) { $option = trim((string)$option); if ($option !== '') $clean[] = $option; }
            $index = (int)($r['correct_option_index'] ?? -1);
            // Mirrors the live memory-question validation: the index refers to the cleaned option list.
            if (count($clean) < 2 || !isset($clean[$index])) continue;
            $rows[] = ['id' => (int)$r['id'], 'prompt' => (string)$r['prompt'], 'image_path' => $r['image_path'] ?? null,
                'correct_answer' => $clean[$index], 'options' => $clean, 'own_options' => true];
        }
    }
    return arcade_mc_items($rows);
}

/** Save standard analytics attempts for both players after a match finishes. Called inside a transaction. */
function arcade_save_match_attempts_locked(array $match, array $questions, array $players): void {
    // Only sources whose snapshot ids are real questions/bank_questions rows can be written to
    // attempts/result_answers. Other Arcade sources are played but not recorded as analytics.
    if (!in_array((string)($match['quiz_type'] ?? 'normal'), ['normal', 'qa', 'true_false'], true)) return;
    $quizType = (($match['quiz_type'] ?? 'normal') === 'qa') ? 'qa' : 'quiz';
    $insAttempt = db()->prepare('INSERT INTO attempts(student_id,course_id,type,material_id,total) VALUES(?,?,?,?,?)');
    $insQa = db()->prepare('INSERT INTO result_answers(attempt_id,bank_question_id,prompt,given_answer,correct_answer,is_correct) VALUES(?,?,?,?,?,?)');
    $insNormal = db()->prepare('INSERT INTO result_answers(attempt_id,question_id,prompt,given_answer,correct_answer,is_correct) VALUES(?,?,?,?,?,?)');
    $updatePlayer = db()->prepare('UPDATE arcade_match_players SET attempt_id=? WHERE id=?');
    foreach ($players as $player) {
        if (!empty($player['attempt_id'])) continue;
        // Anonymous QR participants have no users row: retain the complete match result,
        // but do not create an attempts row with a fake student_id.
        if (empty($player['user_id'])) continue;
        $answers = json_decode((string)($player['answers_json'] ?? '[]'), true);
        if (!is_array($answers)) $answers = [];
        $answerMap = [];
        $isMoleMatch = (($match['template_key'] ?? '') === 'mole');
        foreach ($answers as $answer) {
            if (!is_array($answer) || !isset($answer['question_index'])) continue;
            $questionIndex = (int)$answer['question_index'];
            if (!$isMoleMatch) {
                $answerMap[$questionIndex] = $answer;
                continue;
            }
            // Whack-a-Mole may have many hits for one question. For academic analytics,
            // keep one representative answer per question and prefer a correct hit.
            // Arcade score/counters still retain every individual hit.
            if (!isset($answerMap[$questionIndex]) || (!empty($answer['is_correct']) && empty($answerMap[$questionIndex]['is_correct']))) {
                $answerMap[$questionIndex] = $answer;
            }
        }
        $insAttempt->execute([(int)$player['user_id'], (int)$match['course_id'], $quizType, (int)$match['quiz_id'], count($questions)]);
        $attemptId = (int)db()->lastInsertId();
        $score = 0;
        $questionIds = array_values(array_unique(array_map(static fn($question) => (int)$question['id'], $questions)));
        $existingIds = [];
        if ($questionIds) {
            $marks = implode(',', array_fill(0, count($questionIds), '?'));
            $table = $quizType === 'qa' ? 'bank_questions' : 'questions';
            $checkSource = db()->prepare("SELECT id FROM {$table} WHERE id IN ({$marks})");
            $checkSource->execute($questionIds);
            $existingIds = array_fill_keys(array_map('intval', $checkSource->fetchAll(PDO::FETCH_COLUMN)), true);
        }
        foreach ($questions as $index => $question) {
            $record = $answerMap[$index] ?? [];
            $given = (string)($record['answer'] ?? '');
            $correct = (string)$question['correct_answer'];
            $ok = !empty($record['is_correct']) && quiz_text_key($given) === quiz_text_key($correct);
            if ($ok) $score++;
            $sourceId = isset($existingIds[(int)$question['id']]) ? (int)$question['id'] : null;
            if ($quizType === 'qa') {
                $insQa->execute([$attemptId, $sourceId, (string)$question['prompt'], $given, $correct, $ok ? 1 : 0]);
            } else {
                $insNormal->execute([$attemptId, $sourceId, (string)$question['prompt'], $given, $correct, $ok ? 1 : 0]);
            }
        }
        db()->prepare('UPDATE attempts SET score=? WHERE id=?')->execute([$score, $attemptId]);
        $updatePlayer->execute([$attemptId, (int)$player['id']]);
    }
}

/**
 * Record unanswered Whack-a-Mole entries when the teacher closes a round or its timer expires.
 * This runs inside the caller's transaction and intentionally does not change the current question.
 */
function arcade_mark_mole_misses_locked(array $match, array $questions, array $players, int $elapsedMs): array {
    $index = (int)($match['current_index'] ?? 0);
    if (!isset($questions[$index])) return $players;
    $update = db()->prepare('UPDATE arcade_match_players SET wrong_count=wrong_count+1,last_answer_index=?,last_is_correct=0,answers_json=? WHERE id=?');
    foreach ($players as $playerIndex => $player) {
        if ((int)($player['last_answer_index'] ?? -1) === $index) continue;
        $answers = json_decode((string)($player['answers_json'] ?? '[]'), true);
        if (!is_array($answers)) $answers = [];
        $answers[] = [
            'question_index' => $index,
            'question_id' => (int)($questions[$index]['id'] ?? 0),
            'answer' => '',
            'is_correct' => false,
            'elapsed_ms' => max(0, min(20000, $elapsedMs)),
            'points' => 0,
            'missed' => true
        ];
        $json = json_encode($answers, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $update->execute([$index, $json, (int)$player['id']]);
        $players[$playerIndex]['last_answer_index'] = $index;
        $players[$playerIndex]['last_is_correct'] = 0;
        $players[$playerIndex]['wrong_count'] = (int)($player['wrong_count'] ?? 0) + 1;
        $players[$playerIndex]['answers_json'] = $json;
    }
    return $players;
}

/** Move a live match forward after both answers arrive or the shared round timer expires. */
function arcade_sync_match_round(int $matchId): ?array {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $q = $pdo->prepare('SELECT * FROM arcade_matches WHERE id=? FOR UPDATE');
        $q->execute([$matchId]);
        $match = $q->fetch();
        if (!$match) { $pdo->rollBack(); return null; }
        // Arcade uses a shared timer. Whack-a-Mole remains open for repeated hits
        // until the shared timer expires; the teacher controls the actual transition.
        if (($match['status'] ?? '') === 'playing') {
            $playersQ = $pdo->prepare('SELECT * FROM arcade_match_players WHERE match_id=? ORDER BY player_slot FOR UPDATE');
            $playersQ->execute([$matchId]);
            $players = $playersQ->fetchAll();
            $index = (int)$match['current_index'];
            $questions = json_decode((string)$match['questions_json'], true);
            if (!is_array($questions)) $questions = [];
            $elapsedQ = $pdo->prepare('SELECT COALESCE(TIMESTAMPDIFF(MICROSECOND, round_started_at, NOW(3)) DIV 1000, 0) FROM arcade_matches WHERE id=?');
            $elapsedQ->execute([$matchId]);
            $elapsedMs = max(0, (int)$elapsedQ->fetchColumn());
            // Bird players who have spent all three lives are considered finished for
            // subsequent rounds. Store a neutral placeholder answer so match reports keep
            // one row per question without charging an extra life.
            if (($match['template_key'] ?? '') === 'bird') {
                foreach ($players as &$birdPlayer) {
                    if ((int)$birdPlayer['wrong_count'] < 3 || (int)$birdPlayer['last_answer_index'] === $index) continue;
                    $birdAnswers = json_decode((string)$birdPlayer['answers_json'], true);
                    if (!is_array($birdAnswers)) $birdAnswers = [];
                    $birdAnswers[] = [
                        'question_index' => $index, 'question_id' => (int)($questions[$index]['id'] ?? 0),
                        'answer' => '', 'is_correct' => false, 'elapsed_ms' => 0, 'points' => 0, 'eliminated' => true
                    ];
                    $birdJson = json_encode($birdAnswers, JSON_UNESCAPED_UNICODE);
                    $pdo->prepare('UPDATE arcade_match_players SET last_answer_index=?,last_is_correct=0,answers_json=? WHERE id=?')
                        ->execute([$index, $birdJson, (int)$birdPlayer['id']]);
                    $birdPlayer['last_answer_index'] = $index;
                    $birdPlayer['last_is_correct'] = 0;
                    $birdPlayer['answers_json'] = $birdJson;
                }
                unset($birdPlayer);
            }
            $allPlayersAnswered = count($players) > 0;
            foreach ($players as $player) {
                if (($match['template_key'] ?? '') === 'bird' && (int)$player['wrong_count'] >= 3) continue;
                if ((int)$player['last_answer_index'] !== $index) $allPlayersAnswered = false;
            }
            $roundExpired = $elapsedMs >= 20000;
            // In a solo match, the virtual ghost has its own response time. If the learner
            // answers first, keep the round open until the ghost responds; the ghost is not
            // stored as a DB player and never blocks a real multiplayer room.
            if (count($players) === 1 && $allPlayersAnswered && !$roundExpired) {
                $ghostMistakes = 0;
                if (($match['template_key'] ?? '') === 'bird') {
                    for ($gi = 0; $gi < $index; $gi++) {
                        $pastHash = hash('sha256', (string)$match['match_code'] . ':ghost:' . $gi);
                        if ((hexdec(substr($pastHash, 0, 6)) % 100) >= 78) $ghostMistakes++;
                    }
                }
                if (($match['template_key'] ?? '') !== 'bird' || $ghostMistakes < 3) {
                    $ghostHash = hash('sha256', (string)$match['match_code'] . ':ghost:' . $index);
                    $ghostDelayMs = 4200 + (hexdec(substr($ghostHash, 6, 4)) % 6500);
                    if ($elapsedMs < $ghostDelayMs) $allPlayersAnswered = false;
                }
            }
            if ($questions && ($allPlayersAnswered || $roundExpired)) {
                if (($match['template_key'] ?? '') === 'mole') {
                    // Whack-a-Mole is teacher-paced: timeout closes input and records misses,
                    // but the same question and its answers remain visible until arcade-next.
                    if ($roundExpired) {
                        arcade_mark_mole_misses_locked($match, $questions, $players, $elapsedMs);
                    }
                } else {
                    // Missing answers count as a timeout. The racing player loses a little momentum.
                    foreach ($players as $player) {
                        if ((int)$player['last_answer_index'] === $index) continue;
                        if (($match['template_key'] ?? '') === 'bird' && (int)$player['wrong_count'] >= 3) continue;
                        $answers = json_decode((string)$player['answers_json'], true);
                        if (!is_array($answers)) $answers = [];
                        $answers[] = [
                            'question_index' => $index, 'question_id' => (int)($questions[$index]['id'] ?? 0),
                            'answer' => '', 'is_correct' => false, 'elapsed_ms' => 20000, 'points' => 0
                        ];
                        $progress = max(0, (int)$player['progress'] - (($match['template_key'] ?? '') === 'race' ? 1 : 0));
                        $pdo->prepare('UPDATE arcade_match_players SET progress=?,wrong_count=wrong_count+1,last_answer_index=?,last_is_correct=0,answers_json=? WHERE id=?')
                            ->execute([$progress, $index, json_encode($answers, JSON_UNESCAPED_UNICODE), (int)$player['id']]);
                    }
                    if ($index + 1 >= count($questions)) {
                        $pdo->prepare("UPDATE arcade_matches SET status='finished',updated_at=NOW() WHERE id=?")->execute([$matchId]);
                        $playersQ = $pdo->prepare('SELECT * FROM arcade_match_players WHERE match_id=? ORDER BY player_slot FOR UPDATE');
                        $playersQ->execute([$matchId]);
                        arcade_save_match_attempts_locked($match, $questions, $playersQ->fetchAll());
                    } else {
                        $pdo->prepare('UPDATE arcade_matches SET current_index=?,round_started_at=NOW(3),updated_at=NOW() WHERE id=?')
                            ->execute([$index + 1, $matchId]);
                    }
                }
            }
        }
        $q = $pdo->prepare('SELECT * FROM arcade_matches WHERE id=?');
        $q->execute([$matchId]);
        $fresh = $q->fetch();
        $pdo->commit();
        return $fresh ?: null;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** Local image paths of rows in $table (scoped by $scopeColumn = $scopeId) whose id is not in $keepIds.
 * Callers collect these before deleting the rows and call delete_file() after the write succeeds. */
function collect_unkept_image_paths(string $table, string $scopeColumn, int $scopeId, array $keepIds): array {
    if (!in_array($table, ['bank_questions','fill_blank_items','sentence_builder_items'], true)) return [];
    $keep = array_map('intval', $keepIds);
    $st = db()->prepare("SELECT id,image_path FROM `{$table}` WHERE `{$scopeColumn}`=?");
    $st->execute([$scopeId]);
    $paths = [];
    foreach ($st->fetchAll() as $row) {
        $path = trim((string)($row['image_path'] ?? ''));
        if ($path !== '' && !in_array((int)$row['id'], $keep, true)) $paths[] = $path;
    }
    return $paths;
}

function delete_file(?string $path): void {
    if (!$path || !preg_match('~^public/uploads/(?:backgrounds/)?[a-f0-9]{24,40}\.(?:jpg|jpeg|png|webp|gif|mp3|wav|ogg|webm|m4a)$~i', $path)) return;
    $full = dirname(__DIR__).'/'.$path;
    if (!is_file($full)) return;

    try {
        $pdo = db();
        // Never unlink while the current write transaction is still open: a later
        // rollback could restore the old database reference after the file is gone.
        if ($pdo->inTransaction()) return;

        $extension = strtolower((string)pathinfo($path, PATHINFO_EXTENSION));
        if (in_array($extension,['jpg','jpeg','png','webp','gif'],true)) {
            $references = [
                ['questions','image_path'], ['quiz_answers','image_path'],
                ['bank_questions','image_path'], ['fill_blank_items','image_path'],
                ['sentence_builder_items','image_path'], ['letter_builder_items','image_path'],
                ['flashcards','front_image_path'], ['flashcards','back_image_path'],
                ['matching_pairs','prompt_image_path'], ['matching_pairs','answer_image_path'],
                ['memory_cards','image_path'], ['roulette_segments','image_path'],
                ['live_quiz_questions','image_url'],
                ['live_quiz_answers','image_url']
            ];
            foreach ($references as [$table,$column]) {
                try {
                    $q=$pdo->prepare("SELECT 1 FROM `{$table}` WHERE `{$column}`=? LIMIT 1");
                    $q->execute([$path]);
                    if ($q->fetchColumn()) return;
                } catch (PDOException $e) {
                    $state=(string)$e->getCode();
                    if (!in_array($state,['42S02','42S22'],true)) return;
                }
            }
            try {
                $q=$pdo->prepare("SELECT 1 FROM user_preferences WHERE pref_key='background_path' AND pref_value=? LIMIT 1");
                $q->execute([$path]);
                if($q->fetchColumn())return;
            } catch(PDOException $e) {
                if(!in_array((string)$e->getCode(),['42S02','42S22'],true))return;
            }
            // Live snapshots may embed an image path in JSON payloads.
            foreach ([['live_quiz_questions','payload_json'],['live_sessions','appearance_json']] as [$table,$column]) {
                try {
                    $q=$pdo->prepare("SELECT 1 FROM `{$table}` WHERE `{$column}` LIKE ? LIMIT 1");
                    $q->execute(['%'.$path.'%']);
                    if($q->fetchColumn())return;
                } catch(PDOException $e) {
                    if(!in_array((string)$e->getCode(),['42S02','42S22'],true))return;
                }
            }
        } else {
            $audioReferences = [
                ['sentence_builder_items','audio_url'], ['fill_blank_items','audio_url'],
                ['memory_cards','audio_url'], ['flashcards','front_audio_path'],
                ['flashcards','back_audio_path']
            ];
            foreach ($audioReferences as [$table,$column]) {
                try {
                    $q=$pdo->prepare("SELECT 1 FROM `{$table}` WHERE `{$column}`=? LIMIT 1");
                    $q->execute([$path]);
                    if($q->fetchColumn())return;
                } catch(PDOException $e) {
                    if(!in_array((string)$e->getCode(),['42S02','42S22'],true))return;
                }
            }
        }
    } catch(Throwable $e) {
        error_log('[QuizSpace file reference check] '.$e->getMessage());
        return; // Preserve the file if reference state cannot be determined safely.
    }
    @unlink($full);
}


function ensure_premium_columns(): void {
    static $done = false;
    if ($done) return;
    $pdo = db();
    // The Live launch path used to inspect INFORMATION_SCHEMA and recreate/check
    // Premium support tables on every new request. Keep a DB-backed migration marker.
    $premiumSchemaVersion = '20261205_1';
    try {
        $version = $pdo->query("SELECT schema_version FROM quizspace_schema_versions WHERE schema_key='premium' LIMIT 1")->fetchColumn();
        if ((string)$version === $premiumSchemaVersion) { $done = true; return; }
    } catch (PDOException $schemaVersionError) {
        if ((string)$schemaVersionError->getCode() !== '42S02') throw $schemaVersionError;
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS quizspace_schema_versions (
        schema_key VARCHAR(64) NOT NULL PRIMARY KEY,
        schema_version VARCHAR(32) NOT NULL,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $columns = [
        'is_premium' => "ADD COLUMN is_premium TINYINT(1) NOT NULL DEFAULT 0",
        'subscription_expires_at' => "ADD COLUMN subscription_expires_at DATETIME NULL",
    ];
    foreach ($columns as $name => $alter) {
        $q = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME=?");
        $q->execute([$name]);
        if (!(int)$q->fetchColumn()) $pdo->exec("ALTER TABLE users {$alter}");
    }
    // DB-backed application settings. Environment variables remain the bootstrap fallback.
    $pdo->exec("CREATE TABLE IF NOT EXISTS app_settings (
        setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
        setting_value VARCHAR(255) NOT NULL,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $defaults = [
        'premium_price_uah' => number_format((float)env('DONATELLO_SUB_PRICE','50'), 2, '.', ''),
        'premium_duration_days' => '30',
        'premium_currency' => strtoupper(trim(env('DONATELLO_SUB_CURRENCY','UAH'))),
        'premium_enabled' => '1',
    ];
    $seed = $pdo->prepare("INSERT INTO app_settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_key=setting_key");
    foreach ($defaults as $k => $v) $seed->execute([$k,$v]);

    $pdo->exec("CREATE TABLE IF NOT EXISTS donatello_payments (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        user_id INT UNSIGNED NOT NULL,
        match_code VARCHAR(40) NOT NULL UNIQUE,
        expected_amount DECIMAL(12,2) NOT NULL,
        currency VARCHAR(8) NOT NULL DEFAULT 'UAH',
        status VARCHAR(30) NOT NULL DEFAULT 'pending',
        donatello_pub_id VARCHAR(120) DEFAULT NULL,
        donor_name VARCHAR(255) DEFAULT NULL,
        message TEXT DEFAULT NULL,
        paid_amount DECIMAL(12,2) DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        matched_at DATETIME NULL,
        premium_activated_at DATETIME NULL,
        INDEX(user_id), INDEX(status), INDEX(donatello_pub_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $markVersion = $pdo->prepare("INSERT INTO quizspace_schema_versions(schema_key,schema_version) VALUES('premium',?) ON DUPLICATE KEY UPDATE schema_version=VALUES(schema_version)");
    $markVersion->execute([$premiumSchemaVersion]);
    $done = true;
}

function app_setting(string $key, ?string $default = null): ?string {
    ensure_premium_columns();
    $q = db()->prepare('SELECT setting_value FROM app_settings WHERE setting_key=? LIMIT 1');
    $q->execute([$key]);
    $value = $q->fetchColumn();
    return $value === false ? $default : (string)$value;
}

function set_app_setting(string $key, string $value): void {
    ensure_premium_columns();
    db()->prepare("INSERT INTO app_settings(setting_key,setting_value) VALUES(?,?)
        ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)")
        ->execute([$key,$value]);
}

function premium_price(): float {
    return max(0, (float)app_setting('premium_price_uah', env('DONATELLO_SUB_PRICE','50')));
}
function premium_duration_days(): int { return max(1, min(3650, (int)app_setting('premium_duration_days', '30'))); }
function premium_currency(): string {
    $v = strtoupper(trim((string)app_setting('premium_currency', env('DONATELLO_SUB_CURRENCY','UAH'))));
    return preg_match('/^[A-Z]{3}$/', $v) ? $v : 'UAH';
}
function premium_enabled(): bool { return app_setting('premium_enabled', '1') === '1'; }
function premium_currency_label(?string $currency = null): string { $v = strtoupper(trim($currency ?: premium_currency())); return $v === 'UAH' ? 'грн' : $v; }

function donatello_config(): array {
    return [
        'page_url' => rtrim(trim(env('DONATELLO_PAGE_URL','')), '/'),
        'api_token' => trim(env('DONATELLO_API_TOKEN','')),
        'price' => premium_price(),
        'currency' => premium_currency(),
        'duration_days' => premium_duration_days(),
        'enabled' => premium_enabled(),
    ];
}

function donatello_ready(): bool {
    $c = donatello_config();
    return $c['enabled'] && $c['page_url'] !== '' && $c['api_token'] !== '' && $c['price'] > 0;
}

function donatello_log(string $message, array $context=[]): void {
    $dir = dirname(__DIR__) . '/storage';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    @file_put_contents($dir.'/donatello_payments.log', date('Y-m-d H:i:s').' | '.$message.' | '.json_encode($context, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).PHP_EOL, FILE_APPEND);
}

function donatello_http_get(string $url, string $token): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['X-Token: '.$token, 'Accept: application/json', 'User-Agent: QuizSpace/1.0'],
    ]);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($body === false || $err) throw new RuntimeException('Donatello API connection failed: '.$err);
    $json = json_decode($body, true);
    if (!is_array($json)) throw new RuntimeException('Donatello API returned invalid JSON');
    if ($code < 200 || $code >= 300 || (($json['success'] ?? true) === false && $code !== 200)) {
        throw new RuntimeException('Donatello API error HTTP '.$code.': '.($json['message'] ?? 'unknown error'));
    }
    return $json;
}

function donatello_new_payment(int $userId): array {
    ensure_premium_columns();
    $c = donatello_config();
    if (!donatello_ready()) throw new RuntimeException('Donatello ще не налаштовано адміністратором.');
    // Один пользователь — один активный платёж. Это дополнительная защита
    // от повторной отправки формы и случайного обновления страницы.
    $existing = db()->prepare("SELECT * FROM donatello_payments WHERE user_id=? AND status='pending' ORDER BY id DESC LIMIT 1");
    $existing->execute([$userId]);
    $row = $existing->fetch();
    if ($row) {
        return [
            'id'=>(int)$row['id'],
            'code'=>$row['match_code'],
            'amount'=>(float)$row['expected_amount'],
            'currency'=>$row['currency'],
            'page_url'=>$c['page_url'],
        ];
    }
    $code = 'QS-' . $userId . '-' . strtoupper(bin2hex(random_bytes(3)));
    db()->prepare('INSERT INTO donatello_payments(user_id,match_code,expected_amount,currency,status) VALUES(?,?,?,?,?)')
        ->execute([$userId,$code,$c['price'],$c['currency'],'pending']);
    return ['code'=>$code,'amount'=>$c['price'],'currency'=>$c['currency'],'page_url'=>$c['page_url']];
}

function donatello_extract_donates(array $response): array {
    $items = $response['content'] ?? $response['donates'] ?? [];
    return is_array($items) ? $items : [];
}

/**
 * Donatello is a creator-page matching flow: the user pays on their page and
 * puts our unique code into the donation message. We reconcile it against the
 * read-only /api/v1/donates API instead of trusting a browser redirect.
 */
function donatello_sync_pending_payments(?int $userId = null, int $maxPages = 5, ?bool &$skipped = null): int {
    $skipped = false;
    ensure_premium_columns();
    $c = donatello_config();
    if (($userId !== null && $userId <= 0) || $c['api_token'] === '') return 0;
    $sql = "SELECT p.*,u.role,u.name,u.email FROM donatello_payments p JOIN users u ON u.id=p.user_id WHERE p.status='pending' AND u.role='teacher'";
    $sql .= ' ORDER BY p.id DESC LIMIT 200';
    $q = db()->query($sql);
    $pending = $q->fetchAll();
    if (!$pending) return 0;
    $byCode = [];
    foreach ($pending as $payment) $byCode[strtoupper($payment['match_code'])] = $payment;
    $donates = [];
    $maxPages = max(1, min(10, $maxPages));
    $pdo = db();
    $lockName = 'quizspace_donatello_api_sync';
    $lock = (int)$pdo->query("SELECT GET_LOCK('{$lockName}', 0)")->fetchColumn();
    if ($lock !== 1) {
        $skipped = true;
        return 0;
    }
    try {
        $lastSync = (int)app_setting('donatello_sync_last_attempt', '0');
        if ($lastSync > 0 && time() - $lastSync < 60) {
            $skipped = true;
            return 0;
        }
        set_app_setting('donatello_sync_last_attempt', (string)time());
        try {
            for ($page = 0; $page < $maxPages; $page++) {
                if ($page > 0) usleep(1000000); // Donatello throttles frequent API requests.
                $resp = donatello_http_get('https://donatello.to/api/v1/donates?page='.$page.'&size=20', $c['api_token']);
                $batch = donatello_extract_donates($resp);
                $donates = array_merge($donates, $batch);
                if (count($batch) < 20) break;
            }
        } catch (Throwable $e) {
            donatello_log('sync failed', ['user_id'=>$userId,'error'=>$e->getMessage()]);
            throw $e;
        }
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('{$lockName}')");
    }
    $activated = 0;
    foreach ($donates as $donate) {
        $message = trim((string)($donate['message'] ?? ''));
        if ($message === '') continue;
        $payment = null;
        foreach ($byCode as $code => $candidate) {
            if (preg_match('/(?<![A-Z0-9])'.preg_quote($code,'/').'(?![A-Z0-9])/i', $message)) { $payment = $candidate; break; }
        }
        if (!$payment) continue;
        $pubId = trim((string)($donate['pubId'] ?? $donate['id'] ?? ''));
        $amount = (float)str_replace(',', '.', (string)($donate['amount'] ?? 0));
        $currency = strtoupper((string)($donate['currency'] ?? $c['currency']));
        if ($amount + 0.0001 < (float)$payment['expected_amount'] || $currency !== strtoupper((string)$payment['currency'])) continue;
        try {
            $pdo->beginTransaction();
            $lock = $pdo->prepare("SELECT * FROM donatello_payments WHERE id=? AND status='pending' FOR UPDATE");
            $lock->execute([(int)$payment['id']]);
            $locked = $lock->fetch();
            if (!$locked) { $pdo->rollBack(); continue; }
            if ($pubId !== '') {
                $dupe = $pdo->prepare('SELECT id FROM donatello_payments WHERE donatello_pub_id=? LIMIT 1');
                $dupe->execute([$pubId]);
                $existingId = $dupe->fetchColumn();
                if ($existingId && (int)$existingId !== (int)$payment['id']) { $pdo->rollBack(); continue; }
            }
            $pdo->prepare('UPDATE donatello_payments SET status="paid",donatello_pub_id=?,donor_name=?,message=?,paid_amount=?,matched_at=NOW() WHERE id=?')
                ->execute([$pubId ?: null,(string)($donate['clientName'] ?? ''),$message,$amount,(int)$payment['id']]);
            $days = premium_duration_days();
            $pdo->prepare("UPDATE users SET is_premium=1, subscription_expires_at=DATE_ADD(GREATEST(COALESCE(subscription_expires_at,NOW()),NOW()), INTERVAL {$days} DAY) WHERE id=?")
                ->execute([(int)$payment['user_id']]);
            $pdo->prepare('UPDATE donatello_payments SET premium_activated_at=NOW() WHERE id=?')->execute([(int)$payment['id']]);
            $expires = $pdo->prepare('SELECT subscription_expires_at FROM users WHERE id=?');
            $expires->execute([(int)$payment['user_id']]);
            $expiresAt = (string)$expires->fetchColumn();
            $pdo->commit();
            $activated++;
            unset($byCode[strtoupper($payment['match_code'])]);
            donatello_log('premium activated', ['user_id'=>$payment['user_id'],'payment_id'=>$payment['id'],'pub_id'=>$pubId,'amount'=>$amount,'code'=>$payment['match_code']]);
            try {
                if (!send_premium_renewal_notice(
                    (string)($payment['email'] ?? ''),
                    (string)($payment['name'] ?? ''),
                    $expiresAt,
                    $amount,
                    $currency
                )) {
                    donatello_log('renewal email delivery failed', ['user_id'=>$payment['user_id'],'payment_id'=>$payment['id']]);
                }
            } catch (Throwable $e) {
                donatello_log('renewal email delivery failed', ['user_id'=>$payment['user_id'],'payment_id'=>$payment['id'],'error'=>$e->getMessage()]);
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            donatello_log('activation failed', ['user_id'=>$payment['user_id'],'payment_id'=>$payment['id'],'error'=>$e->getMessage()]);
        }
    }
    return $activated;
}

function donatello_sync_user(int $userId): int {
    try { return donatello_sync_pending_payments($userId, 2); }
    catch (Throwable $e) { return 0; }
}

function premium_active(?array $user): bool {
    if (!$user) return false;
    if (!array_key_exists('is_premium',$user) || !array_key_exists('subscription_expires_at',$user)) {
        ensure_premium_columns();
        $s=db()->prepare('SELECT is_premium,subscription_expires_at FROM users WHERE id=?');
        $s->execute([(int)$user['id']]);
        $fresh=$s->fetch();
        if ($fresh) { $user=array_merge($user,$fresh); }
    }
    $expires = $user['subscription_expires_at'] ?? null;
    if (!$expires) return (int)($user['is_premium'] ?? 0) === 1;
    $expiry = strtotime((string)$expires);
    if ($expiry === false || $expiry <= time()) return false;

    // The expiration date is authoritative. Repair the legacy/incorrect flag
    // so a valid paid-through date cannot leave Premium inaccessible.
    if ((int)($user['is_premium'] ?? 0) !== 1) {
        ensure_premium_columns();
        db()->prepare('UPDATE users SET is_premium=1 WHERE id=? AND subscription_expires_at=?')
            ->execute([(int)$user['id'], (string)$expires]);
    }
    return true;
}

function quiz_type_limit_key(string $type): string {
    $type = strtolower(trim($type));
    return match ($type) {
        'normal', 'quiz' => 'normal',
        'truefalse', 'true_false' => 'true_false',
        'fill' => 'fill',
        'sentence' => 'sentence',
        'letters', 'letter-scramble' => 'letters',
        'flashcards', 'legacy-flashcards', 'flashcard' => 'flashcards',
        'qa' => 'qa',
        'matching' => 'matching',
        'roulette' => 'roulette',
        'memory' => 'memory',
        'pairs' => 'pairs',
        default => $type,
    };
}

/**
 * Free teacher: one saved quiz of each kind across all owned courses.
 * Premium/admin: no creation limit.
 * Existing items can always be edited; only creation is blocked.
 */
function require_quiz_type_capacity(array $user, int $courseId, string $type, int $excludeId = 0): void {
    if (($user['role'] ?? '') === 'admin') return;
    if (premium_active($user)) return;
    if (!$courseId || !can_manage_course($courseId, $user)) {
        throw new RuntimeException('Forbidden');
    }

    $key = quiz_type_limit_key($type);
    $labels = ['normal'=>'звичайного тесту','true_false'=>'режиму «Правда чи хиба»','fill'=>'вставлення пропущеного слова','sentence'=>'відновлення порядку слів','letters'=>'складання слова','flashcards'=>'навчальних карток','qa'=>'режиму «Питання — відповідь»','matching'=>'зіставлення','roulette'=>'рулетки','memory'=>'закритих карток','pairs'=>'гри «Знайди однакові пари»'];
    $label = $labels[$key] ?? $key;
    $params = [(int)$user['id']];
    $whereExclude = '';
    if ($excludeId > 0) {
        $whereExclude = ' AND q.id <> ?';
        $params[] = $excludeId;
    }

    $sql = match ($key) {
        'normal' => "SELECT COUNT(*) FROM quizzes q JOIN courses c ON c.id=q.course_id WHERE c.teacher_id=? AND COALESCE(q.quiz_type,'normal')='normal'{$whereExclude}",
        'true_false', 'fill', 'sentence', 'letters', 'flashcards', 'qa' => "SELECT COUNT(*) FROM quizzes q JOIN courses c ON c.id=q.course_id WHERE c.teacher_id=? AND q.quiz_type=?{$whereExclude}",
        'matching' => "SELECT COUNT(*) FROM matching_sets m JOIN courses c ON c.id=m.course_id WHERE c.teacher_id=?",
        'roulette' => "SELECT COUNT(*) FROM roulette_sets r JOIN courses c ON c.id=r.course_id WHERE c.teacher_id=?",
        'memory' => "SELECT COUNT(*) FROM memory_sets m JOIN courses c ON c.id=m.course_id WHERE c.teacher_id=? AND m.game_mode='flip'",
        'pairs' => "SELECT COUNT(*) FROM memory_sets m JOIN courses c ON c.id=m.course_id WHERE c.teacher_id=? AND m.game_mode='pairs'",
        default => null,
    };
    if ($sql === null) return;

    if (in_array($key, ['true_false','fill','sentence','letters','flashcards','qa'], true)) {
        array_splice($params, 1, 0, [$key]);
    }
    $st = db()->prepare($sql);
    $st->execute($params);
    if ((int)$st->fetchColumn() >= 1) {
        throw new RuntimeException("Без Premium можна створити лише один квиз типу «{$label}». Видаліть існуючий або оформіть Premium.");
    }
}

/** Per-room reconnect cookie lets a participant restore the same Live identity after a PHP session expires. */
function live_player_cookie_name(int $sessionId): string {
    return 'qs_live_player_' . max(0, $sessionId);
}

function live_set_player_reconnect_cookie(int $sessionId, string $token): void {
    if ($sessionId < 1 || !preg_match('/^[a-f0-9]{64}$/', $token)) return;
    $basePath = (string)(parse_url(base_url(), PHP_URL_PATH) ?? '/');
    $path = rtrim($basePath, '/') . '/';
    if ($path === '') $path = '/';
    setcookie(live_player_cookie_name($sessionId), $token, [
        'expires' => time() + 7 * 86400,
        'path' => $path,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/** Return an authenticated participant row using the PHP session first, then the room-specific token. */
function live_resolve_player(int $sessionId): ?array {
    if ($sessionId < 1) return null;
    $playerId = (int)($_SESSION['live_player_id'] ?? 0);
    $sessionToken = (string)($_SESSION['live_player_token'] ?? '');
    if ($playerId > 0 && preg_match('/^[a-f0-9]{64}$/', $sessionToken)) {
        $q = db()->prepare('SELECT id,session_id,nickname,avatar,player_token,score,team_id,join_after_question,last_seen_at FROM live_session_players WHERE id=? AND session_id=? AND player_token=? LIMIT 1');
        $q->execute([$playerId, $sessionId, $sessionToken]);
        $player = $q->fetch();
        if ($player) return $player;
    }
    $cookieToken = (string)($_COOKIE[live_player_cookie_name($sessionId)] ?? '');
    if (!preg_match('/^[a-f0-9]{64}$/', $cookieToken)) return null;
    $q = db()->prepare('SELECT id,session_id,nickname,avatar,player_token,score,team_id,join_after_question,last_seen_at FROM live_session_players WHERE session_id=? AND player_token=? LIMIT 1');
    $q->execute([$sessionId, $cookieToken]);
    $player = $q->fetch();
    if (!$player) return null;
    $_SESSION['live_player_id'] = (int)$player['id'];
    $_SESSION['live_player_token'] = (string)$player['player_token'];
    return $player;
}

/**
 * Check that a Live-player POST originated from this application origin.
 * The room-specific HttpOnly cookie is already checked by live_resolve_player();
 * this second check lets an existing player recover after PHP rotates an expired
 * session and therefore issues a new CSRF token while the page is still open.
 */
function live_player_same_origin_request(): bool {
    $base = parse_url(base_url());
    if (!is_array($base) || empty($base['host'])) return false;
    $expectedScheme = strtolower((string)($base['scheme'] ?? 'https'));
    $expectedHost = strtolower((string)$base['host']);
    $expectedPort = (int)($base['port'] ?? ($expectedScheme === 'https' ? 443 : 80));

    $candidate = trim((string)($_SERVER['HTTP_ORIGIN'] ?? ''));
    if ($candidate === '') $candidate = trim((string)($_SERVER['HTTP_REFERER'] ?? ''));
    if ($candidate === '') return false;
    $actual = parse_url($candidate);
    if (!is_array($actual) || empty($actual['host'])) return false;
    $actualScheme = strtolower((string)($actual['scheme'] ?? ''));
    $actualHost = strtolower((string)$actual['host']);
    $actualPort = (int)($actual['port'] ?? ($actualScheme === 'https' ? 443 : 80));
    return hash_equals($expectedScheme, $actualScheme)
        && hash_equals($expectedHost, $actualHost)
        && $expectedPort === $actualPort;
}

/**
 * Older Live matching snapshots stored ordered numeric IDs. Add opaque right-side
 * keys once and persist them so a learner cannot infer the correct relation from
 * answer ID/order. The private answer_id remains server-side only.
 */
function live_ensure_matching_keys(int $questionId, array $payload): array {
    $pairs = is_array($payload['pairs'] ?? null) ? $payload['pairs'] : [];
    $changed = false;
    $seenLeft = [];
    $seenRight = [];
    foreach ($pairs as $index => &$pair) {
        if (!is_array($pair)) { $pair = []; $changed = true; }
        $left = (string)($pair['left_id'] ?? '');
        if ($left === '' || ctype_digit($left) || isset($seenLeft[$left])) {
            $left = bin2hex(random_bytes(8));
            $pair['left_id'] = $left;
            $changed = true;
        }
        $seenLeft[$left] = true;

        $right = (string)($pair['right_id'] ?? '');
        if ($right === '' || ctype_digit($right) || isset($seenRight[$right])) {
            $right = bin2hex(random_bytes(12));
            $pair['right_id'] = $right;
            $changed = true;
        }
        $seenRight[$right] = true;
    }
    unset($pair);
    if ($changed && $questionId > 0) {
        $payload['pairs'] = $pairs;
        db()->prepare("UPDATE live_quiz_questions SET payload_json=? WHERE id=? AND answer_mode='matching'")
            ->execute([json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $questionId]);
    }
    $payload['pairs'] = $pairs;
    return $payload;
}

/**
 * Normalize closed-card payloads from both current and older Memory/Live formats.
 * The returned shape is stable for the player, host, and API handlers.
 */
function live_normalize_closed_cards(array $cards): array {
    $normalized = [];
    $seenIds = [];
    foreach ($cards as $index => $rawCard) {
        if (!is_array($rawCard)) continue;

        $id = trim((string)($rawCard['id'] ?? $rawCard['card_id'] ?? ''));
        if ($id === '') $id = 'legacy-card-' . ((int)$index + 1);
        if (isset($seenIds[$id])) $id .= '-' . ((int)$index + 1);
        $seenIds[$id] = true;

        $rawOptions = $rawCard['options'] ?? $rawCard['options_json'] ?? $rawCard['answer_options'] ?? $rawCard['answers'] ?? [];
        if (is_string($rawOptions)) {
            $decoded = json_decode($rawOptions, true);
            $rawOptions = is_array($decoded) ? $decoded : [];
        }
        $options = [];
        $derivedCorrectIndex = -1;
        foreach ((array)$rawOptions as $option) {
            $isCorrectOption = false;
            if (is_array($option)) {
                $isCorrectOption = !empty($option['is_correct']) || !empty($option['correct']);
                $option = (string)($option['answer_text'] ?? $option['text'] ?? $option['value'] ?? $option['label'] ?? '');
            }
            $option = trim((string)$option);
            if ($option === '') continue;
            if ($isCorrectOption) $derivedCorrectIndex = count($options);
            $options[] = $option;
        }

        $correctIndex = (int)($rawCard['correct_option_index'] ?? $rawCard['correct_index'] ?? $rawCard['correct_answer_index'] ?? $derivedCorrectIndex);
        if ($correctIndex < 0 || !isset($options[$correctIndex])) {
            $correctAnswer = trim((string)($rawCard['correct_answer'] ?? $rawCard['correct'] ?? ''));
            if ($correctAnswer !== '') {
                foreach ($options as $optionIndex => $optionText) {
                    if (quiz_text_key(trim($optionText)) === quiz_text_key($correctAnswer)) {
                        $correctIndex = $optionIndex;
                        break;
                    }
                }
            }
        }

        $rawType = strtolower(trim((string)($rawCard['content_type'] ?? $rawCard['card_type'] ?? $rawCard['type'] ?? '')));
        $rawTaskType = strtolower(trim((string)($rawCard['task_type'] ?? $rawCard['activity_type'] ?? '')));
        if (!in_array($rawTaskType, ['fill', 'sentence', 'letters'], true) && in_array($rawType, ['fill', 'sentence', 'letters'], true)) {
            $rawTaskType = $rawType;
        }
        $isTask = in_array($rawTaskType, ['fill', 'sentence', 'letters'], true) || $rawType === 'task';
        $explicitQuestion = in_array($rawType, ['question','quiz','qa','question_card','test'], true);
        $isQuestion = !$isTask && ($explicitQuestion || (count($options) >= 2 && isset($options[$correctIndex])));
        $questionText = (string)($rawCard['question_text'] ?? $rawCard['question'] ?? $rawCard['prompt'] ?? '');
        $textContent = (string)($rawCard['text_content'] ?? $rawCard['description'] ?? '');

        $rawTaskPayload = $rawCard['task_payload'] ?? $rawCard['task_json'] ?? $rawCard['activity_payload'] ?? [];
        if (is_string($rawTaskPayload)) {
            $decodedTask = json_decode($rawTaskPayload, true);
            $rawTaskPayload = is_array($decodedTask) ? $decodedTask : [];
        }
        $taskPayload = is_array($rawTaskPayload) ? $rawTaskPayload : [];
        if ($isTask) {
            if ($rawTaskType === 'fill') {
                $taskPayload = [
                    'sentence_template' => (string)($taskPayload['sentence_template'] ?? $taskPayload['sentence'] ?? ''),
                    'correct_answer' => trim((string)($taskPayload['correct_answer'] ?? $taskPayload['answer'] ?? '')),
                    'options' => array_values(array_filter(array_map(static fn($v) => trim((string)$v), (array)($taskPayload['options'] ?? [])), static fn($v) => $v !== '')),
                    'allow_manual' => !empty($taskPayload['allow_manual']),
                ];
            } elseif ($rawTaskType === 'sentence') {
                $sentence = trim((string)($taskPayload['sentence'] ?? $taskPayload['correct_sentence'] ?? $textContent));
                $tokens = is_array($taskPayload['tokens'] ?? null) ? array_values($taskPayload['tokens']) : [];
                if (!$tokens && $sentence !== '') {
                    $words = preg_split('/\s+/u', $sentence, -1, PREG_SPLIT_NO_EMPTY) ?: [];
                    foreach ($words as $wordIndex => $word) {
                        $tokens[] = ['id' => substr(hash('sha256', $id . '|sentence|' . $wordIndex . '|' . $word), 0, 24), 'text' => $word, 'order' => $wordIndex];
                    }
                }
                $cleanTokens = [];
                $usedTokenIds = [];
                foreach ($tokens as $tokenIndex => $token) {
                    if (!is_array($token)) continue;
                    $word = trim((string)($token['text'] ?? $token['word'] ?? ''));
                    if ($word === '') continue;
                    $tokenId = trim((string)($token['id'] ?? ''));
                    if ($tokenId === '' || isset($usedTokenIds[$tokenId])) $tokenId = substr(hash('sha256', $id . '|sentence|' . $tokenIndex . '|' . $word), 0, 24);
                    $usedTokenIds[$tokenId] = true;
                    $cleanTokens[] = ['id' => $tokenId, 'text' => $word, 'order' => (int)($token['order'] ?? $tokenIndex)];
                }
                usort($cleanTokens, static fn($a, $b) => ($a['order'] <=> $b['order']));
                foreach ($cleanTokens as $tokenIndex => &$token) $token['order'] = $tokenIndex;
                unset($token);
                $expectedWords = preg_split('/\s+/u', $sentence, -1, PREG_SPLIT_NO_EMPTY) ?: [];
                $actualWords = array_map(static fn($token) => (string)$token['text'], $cleanTokens);
                if ($sentence !== '' && $actualWords !== $expectedWords) {
                    $cleanTokens = [];
                    foreach ($expectedWords as $wordIndex => $word) {
                        $cleanTokens[] = ['id' => substr(hash('sha256', $id . '|sentence|' . $wordIndex . '|' . $word), 0, 24), 'text' => $word, 'order' => $wordIndex];
                    }
                }
                $taskPayload = ['sentence' => $sentence, 'tokens' => $cleanTokens];
            } elseif ($rawTaskType === 'letters') {
                $correctAnswer = trim((string)($taskPayload['correct_answer'] ?? $taskPayload['answer'] ?? $textContent));
                $letters = is_array($taskPayload['letters'] ?? null) ? array_values($taskPayload['letters']) : [];
                if (!$letters && $correctAnswer !== '') {
                    $characters = preg_split('//u', $correctAnswer, -1, PREG_SPLIT_NO_EMPTY) ?: str_split($correctAnswer);
                    foreach ($characters as $letterIndex => $letter) {
                        $letters[] = ['id' => substr(hash('sha256', $id . '|letters|' . $letterIndex . '|' . $letter), 0, 24), 'text' => $letter, 'order' => $letterIndex];
                    }
                }
                $cleanLetters = [];
                $usedLetterIds = [];
                foreach ($letters as $letterIndex => $letter) {
                    if (!is_array($letter)) continue;
                    $character = (string)($letter['text'] ?? $letter['letter'] ?? '');
                    if ($character === '') continue;
                    $letterId = trim((string)($letter['id'] ?? ''));
                    if ($letterId === '' || isset($usedLetterIds[$letterId])) $letterId = substr(hash('sha256', $id . '|letters|' . $letterIndex . '|' . $character), 0, 24);
                    $usedLetterIds[$letterId] = true;
                    $cleanLetters[] = ['id' => $letterId, 'text' => $character, 'order' => (int)($letter['order'] ?? $letterIndex)];
                }
                usort($cleanLetters, static fn($a, $b) => ($a['order'] <=> $b['order']));
                foreach ($cleanLetters as $letterIndex => &$letter) $letter['order'] = $letterIndex;
                unset($letter);
                $expectedLetters = preg_split('//u', $correctAnswer, -1, PREG_SPLIT_NO_EMPTY) ?: str_split($correctAnswer);
                $actualLetters = array_map(static fn($letter) => (string)$letter['text'], $cleanLetters);
                if ($correctAnswer !== '' && $actualLetters !== $expectedLetters) {
                    $cleanLetters = [];
                    foreach ($expectedLetters as $letterIndex => $character) {
                        $cleanLetters[] = ['id' => substr(hash('sha256', $id . '|letters|' . $letterIndex . '|' . $character), 0, 24), 'text' => $character, 'order' => $letterIndex];
                    }
                }
                $taskPayload = ['correct_answer' => $correctAnswer, 'letters' => $cleanLetters];
            } else {
                $rawTaskType = '';
                $isTask = false;
            }
        }

        // Old information cards occasionally stored the visible back label in
        // question_text. The back is now intentionally blank, so migrate that
        // legacy text into the revealed content instead of making it disappear.
        if (!$isQuestion && !$isTask && trim($textContent) === '' && trim($questionText) !== '') {
            $textContent = $questionText;
            $questionText = '';
        }

        $normalized[] = [
            'id' => $id,
            'card_number' => (int)($rawCard['card_number'] ?? ($index + 1)),
            'content_type' => $isTask ? 'task' : ($isQuestion ? 'question' : 'info'),
            'task_type' => $isTask ? $rawTaskType : '',
            'task_payload' => $isTask ? $taskPayload : [],
            'question_text' => $questionText,
            'text_content' => $textContent,
            'image_path' => (string)($rawCard['image_path'] ?? $rawCard['image'] ?? ''),
            'audio_url' => (string)($rawCard['audio_url'] ?? $rawCard['audio_path'] ?? ''),
            'options' => $isQuestion ? $options : [],
            'correct_option_index' => $isQuestion ? $correctIndex : -1,
        ];
    }
    return $normalized;
}

/**
 * Keep the closed-card deck identical for every player in one Live room.
 * Only its presentation order and display numbers change; persistent card IDs
 * and task payloads remain untouched.
 */
function live_order_closed_cards(array $cards, int $sessionId, bool $shuffle): array {
    usort($cards, static function ($a, $b) use ($sessionId, $shuffle): int {
        if ($shuffle) {
            $left = hash('sha256', $sessionId . '|' . (string)($a['id'] ?? ''));
            $right = hash('sha256', $sessionId . '|' . (string)($b['id'] ?? ''));
            return strcmp($left, $right);
        }
        return ((int)($a['card_number'] ?? 0)) <=> ((int)($b['card_number'] ?? 0));
    });
    foreach ($cards as $index => &$card) $card['card_number'] = $index + 1;
    unset($card);
    return array_values($cards);
}

/** Verify a task answer against the persisted closed-card payload, never against client-supplied correctness. */
function live_check_closed_card_task_answer(array $card, array $submitted): array {
    $taskType = (string)($card['task_type'] ?? '');
    $payload = is_array($card['task_payload'] ?? null) ? $card['task_payload'] : [];

    if ($taskType === 'fill') {
        $given = trim((string)($submitted['value'] ?? $submitted['answer'] ?? ''));
        $correctAnswer = trim((string)($payload['correct_answer'] ?? ''));
        $options = array_values(array_map('strval', (array)($payload['options'] ?? [])));
        $allowManual = !empty($payload['allow_manual']);
        if ($given === '') throw new RuntimeException('Введіть або оберіть пропущене слово.');
        if (!$allowManual) {
            if (count($options) < 2) throw new RuntimeException('У завданні не налаштовано варіанти відповіді.');
            if (!in_array($given, $options, true)) throw new RuntimeException('Оберіть слово зі списку варіантів.');
        }
        if ($correctAnswer === '') throw new RuntimeException('У завданні не збережено правильну відповідь.');
        return [
            'is_correct' => quiz_text_key($given) === quiz_text_key($correctAnswer),
            'answer_text' => $given,
            'correct_answer' => $correctAnswer,
        ];
    }

    if ($taskType === 'sentence' || $taskType === 'letters') {
        $items = $taskType === 'sentence' ? (array)($payload['tokens'] ?? []) : (array)($payload['letters'] ?? []);
        $items = array_values(array_filter($items, 'is_array'));
        usort($items, static fn($a, $b) => ((int)($a['order'] ?? 0)) <=> ((int)($b['order'] ?? 0)));
        if (count($items) < 2) throw new RuntimeException('У завданні не збережено елементи для складання відповіді.');
        $expectedIds = [];
        $textById = [];
        foreach ($items as $item) {
            $itemId = (string)($item['id'] ?? '');
            if ($itemId === '' || isset($textById[$itemId])) throw new RuntimeException('У завданні пошкоджені ID елементів.');
            $expectedIds[] = $itemId;
            $textById[$itemId] = (string)($item['text'] ?? '');
        }
        $submittedIds = array_values(array_map('strval', (array)($submitted['ids'] ?? [])));
        if (count($submittedIds) !== count($expectedIds) || count(array_unique($submittedIds)) !== count($expectedIds)) {
            throw new RuntimeException('Перемістіть усі елементи до поля відповіді.');
        }
        foreach ($submittedIds as $itemId) if (!isset($textById[$itemId])) throw new RuntimeException('У відповіді є невідомий елемент. Оновіть гру.');
        $givenText = implode($taskType === 'sentence' ? ' ' : '', array_map(static fn($itemId) => $textById[$itemId], $submittedIds));
        $correctText = $taskType === 'sentence'
            ? trim((string)($payload['sentence'] ?? ''))
            : trim((string)($payload['correct_answer'] ?? ''));
        if ($correctText === '' || ($taskType === 'letters' && preg_match('/\s/u', $correctText))) {
            throw new RuntimeException('У завданні не збережено правильну відповідь.');
        }
        // Tile IDs are still validated above (each saved tile must be used once),
        // but they must not decide correctness when visually identical letters are
        // interchangeable. For example, swapping the two distinct P tiles in APPLE
        // still produces the exact same word and must be accepted.
        $givenKey = $taskType === 'letters'
            ? quiz_letters_answer_key($givenText, $correctText)
            : quiz_text_key($givenText);
        return [
            'is_correct' => $givenKey === quiz_text_key($correctText),
            'answer_text' => $givenText,
            'correct_answer' => $correctText,
        ];
    }

    throw new RuntimeException('Цей тип завдання поки не підтримується у Live.');
}

/** Normalize both legacy ID lists and current ID=>true maps into a stable list. */
function live_normalize_card_id_list($raw): array {
    if (!is_array($raw)) return [];
    $ids = [];
    $isList = function_exists('array_is_list')
        ? array_is_list($raw)
        : ($raw === [] || array_keys($raw) === range(0, count($raw) - 1));
    if ($isList) {
        foreach ($raw as $value) {
            if (is_scalar($value) && trim((string)$value) !== '') $ids[] = (string)$value;
        }
    } else {
        foreach ($raw as $key => $value) {
            if (!empty($value) && trim((string)$key) !== '') $ids[] = (string)$key;
        }
    }
    return array_values(array_unique($ids));
}

/** Load an individual board state saved for one Live participant. */
function live_load_player_state(int $sessionId, int $questionId, int $playerId): array {
    $q = db()->prepare('SELECT state_json FROM live_session_player_states WHERE session_id=? AND question_id=? AND player_id=? LIMIT 1');
    $q->execute([$sessionId, $questionId, $playerId]);
    $raw = $q->fetchColumn();
    if (!is_string($raw) || $raw === '') return [];
    $state = json_decode($raw, true);
    return is_array($state) ? $state : [];
}

/** Update last activity at most once every 20 seconds to avoid turning status polling into a write storm. */
function live_touch_player(int $sessionId, array $player): void {
    $playerId = (int)($player['id'] ?? 0);
    if ($sessionId < 1 || $playerId < 1) return;
    $lastSeen = strtotime((string)($player['last_seen_at'] ?? ''));
    if ($lastSeen && (time() - $lastSeen) < 20) return;
    db()->prepare('UPDATE live_session_players SET last_seen_at=CURRENT_TIMESTAMP WHERE id=? AND session_id=?')->execute([$playerId, $sessionId]);
}

function active_live_room_count(int $teacherId): int {
    $s = db()->prepare("SELECT COUNT(*) FROM live_sessions s JOIN live_quizzes q ON q.id=s.quiz_id WHERE q.creator_id=? AND s.status IN ('lobby','running')");
    $s->execute([$teacherId]);
    return (int)$s->fetchColumn();
}

function require_live_room_capacity(array $user): void {
    if (($user['role'] ?? '') === 'admin') return;
    ensure_premium_columns();
    if (premium_active($user)) return;
    if (active_live_room_count((int)$user['id']) >= 1) {
        flash('Без Premium можна мати лише одну активну Live-гру. Завершіть попередню гру або оформіть Premium.');
        redirect('subscribe');
    }
}

/** Award one task score from server-verified accuracy and the remaining server time. */
function live_score_for_accuracy(int $maximum, float $accuracy, int $timeLimit, int $remaining, bool $speedBonus = true): int {
    $maximum = max(0, $maximum);
    $accuracy = max(0.0, min(1.0, $accuracy));
    if ($maximum === 0 || $accuracy === 0.0) return 0;
    if (!$speedBonus) return (int)round($maximum * $accuracy);
    $timeFactor = max(0.0, min(1.0, $remaining / max(1, $timeLimit)));
    return (int)round($maximum * $accuracy * (0.7 + 0.3 * $timeFactor));
}


function ensure_live_tables(): void {
    static $done = false;
    if ($done) return;
    $pdo = db();
    // Live APIs are polled frequently. Persist a version so schema migrations are one-time.
    // Bump this version whenever another Live schema change is added below.
    $liveSchemaVersion = '20261208_5';
    try {
        $version = $pdo->query("SELECT schema_version FROM quizspace_schema_versions WHERE schema_key='live' LIMIT 1")->fetchColumn();
        if ((string)$version === $liveSchemaVersion) { $done = true; return; }
    } catch (PDOException $schemaVersionError) {
        if ((string)$schemaVersionError->getCode() !== '42S02') throw $schemaVersionError;
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS quizspace_schema_versions (
        schema_key VARCHAR(64) NOT NULL PRIMARY KEY,
        schema_version VARCHAR(32) NOT NULL,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    /* Saved Live quizzes: no PIN/QR is stored here. */
    $pdo->exec("CREATE TABLE IF NOT EXISTS live_quizzes (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        course_id INT UNSIGNED NOT NULL,
        creator_id INT UNSIGNED NOT NULL,
        title VARCHAR(180) NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX(course_id), INDEX(creator_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS live_quiz_questions (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        quiz_id INT UNSIGNED NOT NULL,
        prompt TEXT NOT NULL,
        image_url VARCHAR(1000) DEFAULT NULL,
        time_limit INT UNSIGNED NOT NULL DEFAULT 20,
        sort_order INT NOT NULL DEFAULT 0,
        INDEX(quiz_id,sort_order)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS live_quiz_answers (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        question_id INT UNSIGNED NOT NULL,
        answer_text TEXT NOT NULL,
        is_correct TINYINT(1) NOT NULL DEFAULT 0,
        sort_order INT NOT NULL DEFAULT 0,
        INDEX(question_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    ensure_app_column('live_quiz_answers', 'image_url', 'VARCHAR(1000) NULL DEFAULT NULL');
    /* A session is one concrete launch. PIN/QR belong ONLY here. */
    $pdo->exec("CREATE TABLE IF NOT EXISTS live_sessions (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        quiz_id INT UNSIGNED NOT NULL,
        game_code VARCHAR(12) NOT NULL UNIQUE,
        status ENUM('lobby','running','finished') NOT NULL DEFAULT 'lobby',
        current_question INT NOT NULL DEFAULT -1,
        question_started_at TIMESTAMP(6) NULL DEFAULT NULL,
        intermission_until TIMESTAMP(6) NULL DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX(quiz_id), INDEX(status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // SHOW COLUMNS works on shared-hosting MySQL accounts that restrict access
    // to INFORMATION_SCHEMA. The field name is a fixed application constant.
    $hasIntermissionColumn = $pdo->query("SHOW COLUMNS FROM `live_sessions` LIKE 'intermission_until'");
    if (!$hasIntermissionColumn->fetch()) {
        try {
            $pdo->exec('ALTER TABLE live_sessions ADD COLUMN intermission_until TIMESTAMP(6) NULL DEFAULT NULL');
        } catch (PDOException $e) {
            $checkAgain = $pdo->query("SHOW COLUMNS FROM `live_sessions` LIKE 'intermission_until'");
            if (!$checkAgain->fetch()) throw $e;
        }
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS live_session_players (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        session_id INT UNSIGNED NOT NULL,
        nickname VARCHAR(80) NOT NULL,
        avatar VARCHAR(20) NOT NULL DEFAULT '🦊',
        player_token CHAR(64) NOT NULL UNIQUE,
        score INT NOT NULL DEFAULT 0,
        joined_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX(session_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS live_session_responses (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        session_id INT UNSIGNED NOT NULL,
        question_id INT UNSIGNED NOT NULL,
        player_id INT UNSIGNED NOT NULL,
        answer_id INT UNSIGNED NOT NULL,
        is_correct TINYINT(1) NOT NULL DEFAULT 0,
        points INT NOT NULL DEFAULT 0,
        responded_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        UNIQUE KEY one_answer(session_id,question_id,player_id),
        INDEX(session_id,question_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Additive team support for existing Live sessions; old rooms remain individual games.
    $addColumn = static function(string $table, string $column, string $definition) use ($pdo): void {
        if (!preg_match('/^[a-z0-9_]+$/i', $table) || !preg_match('/^[a-z0-9_]+$/i', $column)) {
            throw new InvalidArgumentException('Invalid Live schema identifier.');
        }
        $q = $pdo->query("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
        if ($q->fetch()) return;
        try {
            $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
        } catch (PDOException $e) {
            // Another request may have completed the same additive migration.
            $again = $pdo->query("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
            if (!$again->fetch()) throw $e;
        }
    };
    $addColumn('live_quizzes','source_type','VARCHAR(32) NULL');
    $addColumn('live_quizzes','source_id','INT UNSIGNED NULL');
    $addColumn('live_quiz_questions','answer_mode',"VARCHAR(16) NOT NULL DEFAULT 'choice'");
    $addColumn('live_quiz_questions','letter_tiles_json','MEDIUMTEXT NULL');
    $addColumn('live_quiz_questions','payload_json','MEDIUMTEXT NULL');
    $addColumn('live_session_responses','answer_text','TEXT NULL');
    $addColumn('live_session_responses','correct_count','INT UNSIGNED NOT NULL DEFAULT 0');
    $addColumn('live_session_responses','wrong_count','INT UNSIGNED NOT NULL DEFAULT 0');
    $addColumn('live_session_responses','elapsed_seconds','INT UNSIGNED NOT NULL DEFAULT 0');
    $addColumn('live_sessions','team_mode',"VARCHAR(16) NOT NULL DEFAULT 'individual'");
    $addColumn('live_sessions','team_play_mode',"VARCHAR(16) NOT NULL DEFAULT 'parallel'");
    $addColumn('live_sessions','team_distribution',"VARCHAR(16) NOT NULL DEFAULT 'auto'");
    $addColumn('live_sessions','team_count','INT UNSIGNED NOT NULL DEFAULT 2');
    $addColumn('live_sessions','points_correct','INT NOT NULL DEFAULT 1000');
    $addColumn('live_sessions','speed_bonus','TINYINT(1) NOT NULL DEFAULT 1');
    $addColumn('live_sessions','wrong_penalty','INT NOT NULL DEFAULT 0');
    $addColumn('live_sessions','appearance_json','MEDIUMTEXT NULL');
    $addColumn('live_session_players','team_id','INT UNSIGNED NULL');
    $addColumn('live_session_players','join_after_question','INT NULL DEFAULT NULL');
    $addColumn('live_session_players','last_seen_at','TIMESTAMP NULL DEFAULT NULL');
    $pdo->exec("CREATE TABLE IF NOT EXISTS live_session_teams (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        session_id INT UNSIGNED NOT NULL,
        name VARCHAR(60) NOT NULL,
        color CHAR(7) NOT NULL DEFAULT '#6558e8',
        sort_order INT NOT NULL DEFAULT 0,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_live_team_order(session_id,sort_order),
        INDEX idx_live_teams_session(session_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // CREATE TABLE IF NOT EXISTS does not update an older table. A previous
    // installation may have these tables without sort_order, which makes the
    // host/player queries fail with SQLSTATE[42S22]. Repair them additively.
    $addColumn('live_quiz_questions','sort_order','INT NOT NULL DEFAULT 0');
    $addColumn('live_quiz_answers','sort_order','INT NOT NULL DEFAULT 0');
    $addColumn('live_session_teams','sort_order','INT NOT NULL DEFAULT 0');

    // Durable per-player board state (Find Pairs / Closed Cards). This is separate
    // from the room state so one player's open cards never leak into another's board.
    $pdo->exec("CREATE TABLE IF NOT EXISTS live_session_player_states (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        session_id INT UNSIGNED NOT NULL,
        question_id INT UNSIGNED NOT NULL,
        player_id INT UNSIGNED NOT NULL,
        state_json MEDIUMTEXT NOT NULL,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_live_player_state(session_id,question_id,player_id),
        KEY idx_live_player_states_session(session_id,question_id),
        KEY idx_live_player_states_player(player_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Movable letter/word blocks are transient UI state. The former lock-state
    // table is no longer created or queried; any legacy table is left untouched.

    $markVersion = $pdo->prepare("INSERT INTO quizspace_schema_versions(schema_key,schema_version) VALUES('live',?) ON DUPLICATE KEY UPDATE schema_version=VALUES(schema_version)");
    $markVersion->execute([$liveSchemaVersion]);
    $done = true;
}
/**
 * Repair older Q&A Live snapshots that were stored as free-text questions.
 * Q&A exercises are always multiple-choice: distractors are drawn from the other
 * correct answers in the same snapshot. Existing answer IDs are kept intact so
 * saved responses are never orphaned.
 */
function live_ensure_qa_choice_snapshot(int $quizId): void {
    if ($quizId < 1) return;
    $pdo = db();
    $check = $pdo->prepare("SELECT COUNT(*) FROM live_quiz_questions q WHERE q.quiz_id=? AND (q.answer_mode<>'choice' OR (SELECT COUNT(*) FROM live_quiz_answers a WHERE a.question_id=q.id)<2)");
    $check->execute([$quizId]);
    if ((int)$check->fetchColumn() === 0) return;

    $settingsQuery=$pdo->prepare("SELECT z.source_id,src.qa_option_count FROM live_quizzes z LEFT JOIN quizzes src ON src.id=z.source_id AND z.source_type='qa' WHERE z.id=? LIMIT 1");
    $settingsQuery->execute([$quizId]);$settings=$settingsQuery->fetch()?:[];$wantedOptions=max(2,min(4,(int)($settings['qa_option_count']??4)));
    $poolQuery = $pdo->prepare('SELECT a.answer_text FROM live_quiz_questions q JOIN live_quiz_answers a ON a.question_id=q.id WHERE q.quiz_id=? AND a.is_correct=1 ORDER BY q.sort_order,q.id');
    $poolQuery->execute([$quizId]);
    $pool = [];
    $seen = [];
    foreach ($poolQuery->fetchAll(PDO::FETCH_COLUMN) as $raw) {
        $value = trim((string)$raw);
        $key = quiz_text_key($value);
        if ($key !== '' && !isset($seen[$key])) { $seen[$key] = true; $pool[] = $value; }
    }
    if (count($pool) < 2) return;

    $questionsQuery = $pdo->prepare('SELECT id FROM live_quiz_questions WHERE quiz_id=? ORDER BY sort_order,id');
    $questionsQuery->execute([$quizId]);
    $questions = $questionsQuery->fetchAll(PDO::FETCH_COLUMN);
    $ownedTransaction = !$pdo->inTransaction();
    if ($ownedTransaction) $pdo->beginTransaction();
    try {
        $answersQuery = $pdo->prepare('SELECT id,answer_text,is_correct,sort_order FROM live_quiz_answers WHERE question_id=? ORDER BY sort_order,id');
        $insert = $pdo->prepare('INSERT INTO live_quiz_answers(question_id,answer_text,is_correct,sort_order,image_url) VALUES(?,?,0,?,NULL)');
        $setMode = $pdo->prepare("UPDATE live_quiz_questions SET answer_mode='choice' WHERE id=? AND quiz_id=?");
        foreach ($questions as $questionIdRaw) {
            $questionId = (int)$questionIdRaw;
            $answersQuery->execute([$questionId]);
            $answers = $answersQuery->fetchAll();
            $correctText = '';
            $used = [];
            $nextSort = 0;
            foreach ($answers as $answer) {
                $text = trim((string)$answer['answer_text']);
                $key = quiz_text_key($text);
                if ($key !== '') $used[$key] = true;
                $nextSort = max($nextSort, (int)$answer['sort_order'] + 1);
                if ((int)$answer['is_correct'] === 1 && $correctText === '') $correctText = $text;
            }
            if ($correctText === '') continue;
            foreach ($pool as $candidate) {
                $key = quiz_text_key($candidate);
                if ($key === '' || $key === quiz_text_key($correctText) || isset($used[$key])) continue;
                $insert->execute([$questionId, $candidate, $nextSort++]);
                $used[$key] = true;
                if (count($used) >= $wantedOptions) break;
            }
            if (count($used) >= 2) $setMode->execute([$questionId, $quizId]);
        }
        if ($ownedTransaction) $pdo->commit();
    } catch (Throwable $e) {
        if ($ownedTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** Create a Live quiz snapshot from existing QuizSpace materials without changing the source rows. */
function live_create_from_source(int $courseId, int $creatorId, string $title, string $sourceType, int $sourceId, array $items): int {
    ensure_live_tables();
    $valid=[];
    foreach ($items as $item) {
        $prompt=trim((string)($item['prompt']??''));
        $correct=trim((string)($item['correct']??''));
        $requestedMode=(string)($item['mode']??'choice');
        $mode = (in_array(strtolower(trim($sourceType)), ['qa','question_answer','question-answer'], true))
            ? 'choice'
            : (in_array($requestedMode,['letters','words','matching','text','find_pairs','closed_cards'],true)?$requestedMode:'choice');
        $options=[];$payload=null;
        if ($mode==='matching' && is_array($item['payload']??null)) {
            $pairs=[];
            foreach ((array)($item['payload']['pairs']??[]) as $pair) {
                $left=trim((string)($pair['prompt']??''));
                $right=trim((string)($pair['answer']??''));
                $leftImage=trim((string)($pair['prompt_image']??''));
                $rightImage=trim((string)($pair['answer_image']??''));
                if (($left==='' && $leftImage==='') || ($right==='' && $rightImage==='')) continue;
                $pairs[]=['prompt'=>$left,'answer'=>$right,'prompt_image'=>$leftImage,'answer_image'=>$rightImage];
            }
            if ($prompt==='' || count($pairs)<2) continue;
            $payload=['pairs'=>$pairs];
            $correct='__matching_set__';
        } elseif (in_array($mode,['find_pairs','closed_cards'],true) && is_array($item['payload']??null)) {
            $payload=$item['payload'];
            $boardItems=$mode==='find_pairs'?(array)($payload['slots']??[]):(array)($payload['cards']??[]);
            if ($prompt==='' || count($boardItems)<($mode==='find_pairs'?4:1)) continue;
            $correct=$mode==='find_pairs'?'__find_pairs_board__':'__closed_cards_board__';
        } else {
            if ($prompt==='' || $correct==='') continue;
            if ($mode==='choice') {
                foreach ((array)($item['options']??[]) as $option) {
                    $option=trim((string)$option);
                    if ($option!=='' && !in_array(mb_strtolower($option),array_map('mb_strtolower',$options),true)) $options[]=$option;
                }
                if (!in_array(mb_strtolower($correct),array_map('mb_strtolower',$options),true)) array_unshift($options,$correct);
                if (count($options)<2) continue;
                // Preserve every configured answer option in the Live snapshot.
                // The source editor does not impose a four-option ceiling.
            } else {
                $options=[$correct];
            }
        }
        $tiles=array_values(array_filter((array)($item['tiles']??[]),static fn($x)=>trim((string)$x)!==''));
        $valid[]=['prompt'=>$prompt,'correct'=>$correct,'options'=>$options,'answer_images'=>is_array($item['answer_images']??null)?$item['answer_images']:[],'image'=>trim((string)($item['image']??'')),'time'=>max(5,min(600,(int)($item['time']??60))),'mode'=>$mode,'tiles'=>$tiles,'payload'=>$payload];
    }
    if (!$valid) throw new RuntimeException('У вибраному матеріалі немає достатньо питань із відповідями для Live-гри.');
    $pdo=db();$pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO live_quizzes(course_id,creator_id,title,source_type,source_id) VALUES(?,?,?,?,?)')->execute([$courseId,$creatorId,mb_substr($title,0,180),$sourceType,$sourceId]);
        $liveId=(int)$pdo->lastInsertId();
        $qInsert=$pdo->prepare('INSERT INTO live_quiz_questions(quiz_id,prompt,image_url,time_limit,sort_order,answer_mode,letter_tiles_json,payload_json) VALUES(?,?,?,?,?,?,?,?)');
        $aInsert=$pdo->prepare('INSERT INTO live_quiz_answers(question_id,answer_text,is_correct,sort_order,image_url) VALUES(?,?,?,?,?)');
        foreach ($valid as $i=>$item) {
            $tiles=$item['tiles'];
            if (!$tiles && in_array($item['mode'],['letters','words'],true)) {
                $tiles=$item['mode']==='letters'?(preg_split('//u',$item['correct'],-1,PREG_SPLIT_NO_EMPTY)?:[]):(preg_split('/\s+/u',trim($item['correct']),-1,PREG_SPLIT_NO_EMPTY)?:[]);
                shuffle($tiles);
            }
            $qInsert->execute([$liveId,$item['prompt'],$item['image']?:null,$item['time'],$i,$item['mode'],$tiles?json_encode($tiles,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES):null,null]);
            $questionId=(int)$pdo->lastInsertId();
            if ($item['mode']==='matching' && is_array($item['payload'])) {
                $snapshot=[];
                foreach ($item['payload']['pairs'] as $j=>$pair) {
                    $answerText=trim((string)$pair['answer']);
                    if ($answerText==='') $answerText='Відповідь '.($j+1);
                    $aInsert->execute([$questionId,$answerText,0,$j,($pair['answer_image']??'')!==''?(string)$pair['answer_image']:null]);
                    $answerId=(int)$pdo->lastInsertId();
                    $snapshot[]=[
                        'left_id'=>bin2hex(random_bytes(8)),
                        'right_id'=>bin2hex(random_bytes(12)),
                        'prompt'=>(string)$pair['prompt'],
                        'prompt_image'=>(string)$pair['prompt_image'],
                        'answer_id'=>$answerId,
                        'answer'=>(string)$pair['answer'],
                        'answer_image'=>(string)$pair['answer_image'],
                    ];
                }
                $pdo->prepare('UPDATE live_quiz_questions SET payload_json=? WHERE id=?')->execute([json_encode(['pairs'=>$snapshot],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),$questionId]);
            } elseif (in_array($item['mode'],['find_pairs','closed_cards'],true) && is_array($item['payload'])) {
                $pdo->prepare('UPDATE live_quiz_questions SET payload_json=? WHERE id=?')->execute([json_encode($item['payload'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),$questionId]);
            } else {
                foreach ($item['options'] as $j=>$option) { $answerImage=trim((string)($item['answer_images'][$option]??'')); $aInsert->execute([$questionId,$option,mb_strtolower(trim($option))===mb_strtolower(trim($item['correct']))?1:0,$j,$answerImage!==''?$answerImage:null]); }
            }
        }
        $pdo->commit();return $liveId;
    } catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); throw $e; }
}

function live_new_code(): string {
    $chars='ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    do {
        $code='';
        for($i=0;$i<6;$i++) $code.=$chars[random_int(0,strlen($chars)-1)];
        $s=db()->prepare('SELECT id FROM live_sessions WHERE game_code=? LIMIT 1'); $s->execute([$code]);
    } while($s->fetch());
    return $code;
}

function smtp_read_response($fp): string {
    $data='';
    while (!feof($fp)) {
        $line=fgets($fp,4096);
        if ($line===false) break;
        $data.=$line;
        if (strlen($line)>=4 && $line[3]===' ') break;
    }
    return $data;
}
function smtp_log(string $message): void {
    $line='['.date('Y-m-d H:i:s').'] '.$message."\n";
    @file_put_contents(dirname(__DIR__).'/storage/mail.log',$line,FILE_APPEND|LOCK_EX);
}
function smtp_send(string $to, string $subject, string $body): bool {
    $host=trim(env('SMTP_HOST','smtp.gmail.com'));
    $port=(int)env('SMTP_PORT','587');
    $user=trim(env('SMTP_USER',''));
    $pass=preg_replace('/\s+/','', (string)env('SMTP_PASS',''));
    $from=trim(env('SMTP_FROM',$user));
    $name=trim(env('SMTP_FROM_NAME','QuizSpace'));

    if(!$to || !filter_var($to,FILTER_VALIDATE_EMAIL) || !$user || !$pass){
        smtp_log('SMTP CONFIG ERROR: SMTP_USER/SMTP_PASS/recipient missing or invalid');
        return false;
    }

    // 465 = implicit TLS, 587 = STARTTLS.
    $transport = $port === 465 ? 'ssl://' : 'tcp://';
    $context=stream_context_create([
        'ssl'=>[
            'verify_peer'=>true,
            'verify_peer_name'=>true,
            'allow_self_signed'=>false,
            'SNI_enabled'=>true,
            'peer_name'=>$host
        ]
    ]);

    $fp=@stream_socket_client(
        "{$transport}{$host}:{$port}",
        $errno,$errstr,20,STREAM_CLIENT_CONNECT,$context
    );
    if(!$fp){
        smtp_log("CONNECT {$host}:{$port} failed: {$errno} {$errstr}");
        return false;
    }
    stream_set_timeout($fp,20);

    $r=smtp_read_response($fp);
    if(strpos($r,'220')!==0){
        smtp_log('SERVER GREETING: '.trim($r));
        fclose($fp);
        return false;
    }

    $write=function(string $cmd)use($fp): void {
        fwrite($fp,$cmd."\r\n");
    };

    $write("EHLO quizspace.local");
    $r=smtp_read_response($fp);
    if(strpos($r,'250')===false){
        smtp_log('EHLO: '.trim($r));
        fclose($fp);
        return false;
    }

    if($port !== 465){
        $write("STARTTLS");
        $r=smtp_read_response($fp);
        if(strpos($r,'220')!==0){
            smtp_log('STARTTLS: '.trim($r));
            fclose($fp);
            return false;
        }

        $crypto=stream_socket_enable_crypto($fp,true,STREAM_CRYPTO_METHOD_TLS_CLIENT);
        if($crypto!==true){
            smtp_log('TLS HANDSHAKE FAILED');
            fclose($fp);
            return false;
        }

        $write("EHLO quizspace.local");
        $r=smtp_read_response($fp);
        if(strpos($r,'250')===false){
            smtp_log('EHLO AFTER TLS: '.trim($r));
            fclose($fp);
            return false;
        }
    }

    // Gmail supports AUTH PLAIN with an App Password.
    $write("AUTH PLAIN");
    $r=smtp_read_response($fp);
    if(strpos($r,'334')===false){
        smtp_log('AUTH PLAIN rejected: '.trim($r));
        fclose($fp);
        return false;
    }

    $write(base64_encode("\0".$user."\0".$pass));
    $r=smtp_read_response($fp);
    if(strpos($r,'235')===false){
        smtp_log('AUTH FAILED: '.trim($r));
        fclose($fp);
        return false;
    }

    $write("MAIL FROM:<{$from}>");
    $r=smtp_read_response($fp);
    if(strpos($r,'250')===false){
        smtp_log('MAIL FROM: '.trim($r));
        fclose($fp);
        return false;
    }

    $write("RCPT TO:<{$to}>");
    $r=smtp_read_response($fp);
    if(strpos($r,'250')===false && strpos($r,'251')===false){
        smtp_log('RCPT TO: '.trim($r));
        fclose($fp);
        return false;
    }

    $write("DATA");
    $r=smtp_read_response($fp);
    if(strpos($r,'354')===false){
        smtp_log('DATA: '.trim($r));
        fclose($fp);
        return false;
    }

    $safeSubject=str_replace(["\r","\n"],'',$subject);
    $subjectHeader='=?UTF-8?B?'.base64_encode($safeSubject).'?=';
    $headers="From: {$name} <{$from}>\r\n".
             "To: <{$to}>\r\n".
             "Subject: {$subjectHeader}\r\n".
             "MIME-Version: 1.0\r\n".
             "Content-Type: text/plain; charset=UTF-8\r\n".
             "X-Mailer: QuizSpace\r\n";

    $body=str_replace(["\r\n","\r"],"\n",$body);
    $body=str_replace("\n.","\n..",$body);
    fwrite($fp,$headers."\r\n".$body."\r\n.\r\n");

    $r=smtp_read_response($fp);
    $ok=strpos($r,'250')!==false;
    smtp_log($ok ? "MAIL SENT to {$to}" : 'MESSAGE REJECTED: '.trim($r));

    $write("QUIT");
    @smtp_read_response($fp);
    fclose($fp);
    return $ok;
}

function send_reset_code(string $email, string $code): bool {
    $subject='QuizSpace — код восстановления пароля';
    $message="Ваш код восстановления: {$code}\nКод действует 10 минут.";
    $from=env('MAIL_FROM','no-reply@quizspace.local');
    $headers="MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nFrom: {$from}\r\n";
    return smtp_send($email,$subject,$message);
}


function client_ip(): string {
    return (string)($_SERVER['REMOTE_ADDR'] ?? '');
}
function ip_hash(): string {
    return hash('sha256', client_ip() . '|' . env('APP_KEY','quizspace'));
}
function recent_login_failures(?int $userId=null): int {
    $where = $userId ? 'user_id=?' : 'ip_hash=?';
    $value = $userId ? $userId : ip_hash();
    $q=db()->prepare("SELECT COUNT(*) FROM login_attempts WHERE {$where} AND success=0 AND attempted_at>DATE_SUB(NOW(),INTERVAL 15 MINUTE)");
    $q->execute([$value]); return (int)$q->fetchColumn();
}
function record_login_attempt(?int $userId, bool $success): void {
    db()->prepare('INSERT INTO login_attempts(user_id,ip_hash,success) VALUES(?,?,?)')->execute([$userId,ip_hash(),$success?1:0]);
}
function login_locked(?int $userId=null): bool {
    return recent_login_failures($userId) >= 5;
}
function send_login_code(string $email, string $code): bool {
    $subject='QuizSpace — подтверждение нового устройства';
    $message="Ваш код входа: {$code}\nКод действует 10 минут.\nЕсли это были не вы, измените пароль.";
    $from=env('MAIL_FROM','no-reply@quizspace.local');
    $headers="MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nFrom: {$from}\r\n";
    return smtp_send($email,$subject,$message);
}
function send_premium_renewal_notice(string $email, string $name, string $expiresAt, float $amount, string $currency): bool {
    $expiry = strtotime($expiresAt);
    $expiryLabel = $expiry === false ? $expiresAt : date('d.m.Y H:i', $expiry);
    $subject = 'QuizSpace — підписку Premium продовжено';
    $message = "Вітаємо, {$name}!\n\n".
        "Вашу підписку QuizSpace Premium продовжено.\n".
        "Сума платежу: ".number_format($amount, 2, '.', '')." {$currency}.\n".
        "Підписка активна до: {$expiryLabel}.\n\n".
        "Дякуємо, що користуєтеся QuizSpace!";
    return smtp_send($email, $subject, $message);
}
function remember_device(int $userId): void {
    $raw=bin2hex(random_bytes(32));
    db()->prepare('INSERT INTO user_devices(user_id,device_token_hash,device_name,ip_address,expires_at) VALUES(?,?,?,?,DATE_ADD(NOW(),INTERVAL 180 DAY))')
      ->execute([$userId,hash('sha256',$raw),substr($_SERVER['HTTP_USER_AGENT']??'device',0,255),client_ip()]);
    setcookie('qs_device',$raw,['expires'=>time()+180*86400,'path'=>'/','secure'=>(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'),'httponly'=>true,'samesite'=>'Lax']);
}
function known_device(int $userId): bool {
    $raw=$_COOKIE['qs_device']??'';
    if (!$raw) return false;
    $q=db()->prepare('SELECT 1 FROM user_devices WHERE user_id=? AND device_token_hash=? AND (expires_at IS NULL OR expires_at>NOW()) LIMIT 1');
    $q->execute([$userId,hash('sha256',$raw)]); return (bool)$q->fetchColumn();
}
/** Complete a social login through the same trusted-device checks as password login. */
function quizspace_oauth_complete_login(array $user, string $after = ''): never {
    $userId = (int)($user['id'] ?? 0);
    if ($userId < 1) throw new RuntimeException('Не вдалося визначити обліковий запис QuizSpace.');
    if ($after !== '' && !preg_match('~^[A-Za-z0-9/_-]+$~', $after)) $after = '';
    record_login_attempt($userId, true);

    if (known_device($userId)) {
        session_regenerate_id(true);
        unset($_SESSION['pending_2fa_user'], $_SESSION['dev_2fa_code']);
        $_SESSION['user_id'] = $userId;
        unset($_SESSION['after_login']);
        redirect($after !== '' ? $after : 'home');
    }

    db()->prepare('UPDATE login_codes SET used_at=NOW() WHERE user_id=? AND used_at IS NULL')->execute([$userId]);
    $code = (string)random_int(100000, 999999);
    db()->prepare('INSERT INTO login_codes(user_id,code_hash,expires_at) VALUES(?,?,DATE_ADD(NOW(),INTERVAL 10 MINUTE))')
        ->execute([$userId, password_hash($code, PASSWORD_DEFAULT)]);
    $_SESSION['pending_2fa_user'] = $userId;
    $_SESSION['after_login'] = $after;
    unset($_SESSION['dev_2fa_code']);

    if (!send_login_code((string)($user['email'] ?? ''), $code)) {
        db()->prepare('UPDATE login_codes SET used_at=NOW() WHERE user_id=? AND used_at IS NULL')->execute([$userId]);
        unset($_SESSION['pending_2fa_user'], $_SESSION['after_login']);
        flash('Не вдалося надіслати код підтвердження нового пристрою. Перевірте налаштування SMTP і спробуйте ще раз.');
        redirect('login');
    }

    flash('Підтвердьте новий пристрій: код надіслано на вашу електронну пошту.');
    redirect('verify-device');
}
function assignment_allows(int $contentId, string $contentType, array $u): bool {
    if ($u['role']!=='student') return true;
    $q=db()->prepare("SELECT a.id FROM assignments a
      JOIN assignment_students ast ON ast.assignment_id=a.id
      WHERE a.content_id=? AND a.content_type=? AND ast.student_id=?
      AND a.status='active'
      AND (a.available_from IS NULL OR a.available_from<=NOW())
      AND (a.available_until IS NULL OR a.available_until>=NOW())
      LIMIT 1");
    $q->execute([$contentId,$contentType,$u['id']]);
    if ($q->fetchColumn()) return true;
    // Students may open a material only when the teacher explicitly assigned it.
    // Course membership grants course access, not access to every course activity.
    return false;
}


/** Additive draft storage for programming assignments. Existing free_submissions stay untouched. */
function ensure_code_assignment_workspace_schema(): void {
    static $done = false;
    if ($done) return;
    db()->exec("CREATE TABLE IF NOT EXISTS code_assignment_workspaces (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        assignment_id BIGINT UNSIGNED NOT NULL,
        student_id BIGINT UNSIGNED NOT NULL,
        source_code MEDIUMTEXT NOT NULL,
        stdin_data MEDIUMTEXT NULL,
        code_language VARCHAR(20) NOT NULL DEFAULT 'python',
        status VARCHAR(20) NOT NULL DEFAULT 'draft',
        saved_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        submitted_at DATETIME NULL,
        UNIQUE KEY uq_code_assignment_student (assignment_id, student_id),
        KEY idx_code_workspace_assignment (assignment_id, status),
        KEY idx_code_workspace_student (student_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $done = true;
}


/** Additive storage for student-owned Code Lab projects and teacher review workflow. */
function ensure_student_code_project_schema(): void {
    static $done = false;
    if ($done) return;
    db()->exec("CREATE TABLE IF NOT EXISTS student_code_projects (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        student_id INT NOT NULL,
        title VARCHAR(180) NOT NULL,
        language VARCHAR(20) NOT NULL DEFAULT 'python',
        source_code MEDIUMTEXT NOT NULL,
        shared_teacher_id INT NULL,
        review_status VARCHAR(24) NOT NULL DEFAULT 'draft',
        teacher_feedback TEXT NULL,
        reviewed_by INT NULL,
        reviewed_at DATETIME NULL,
        submitted_at DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_code_projects_student(student_id),
        KEY idx_code_projects_teacher(shared_teacher_id),
        KEY idx_code_projects_review(shared_teacher_id, review_status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // Older installations already have the basic project table. Add only missing review fields.
    $check = db()->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='student_code_projects' AND COLUMN_NAME=?");
    $columns = [
        'review_status' => "VARCHAR(24) NOT NULL DEFAULT 'draft'",
        'stdin_data' => 'MEDIUMTEXT NULL',
        'teacher_feedback' => 'TEXT NULL',
        'reviewed_by' => 'INT NULL',
        'reviewed_at' => 'DATETIME NULL',
        'submitted_at' => 'DATETIME NULL',
    ];
    foreach ($columns as $name => $definition) {
        $check->execute([$name]);
        if (!(int)$check->fetchColumn()) {
            db()->exec("ALTER TABLE student_code_projects ADD COLUMN {$name} {$definition}");
        }
    }
    db()->exec("CREATE TABLE IF NOT EXISTS student_code_project_files (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        project_id BIGINT UNSIGNED NOT NULL,
        file_path VARCHAR(500) NOT NULL,
        file_name VARCHAR(255) NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_student_project_files_project(project_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $done = true;
}
