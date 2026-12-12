<?php
require __DIR__.'/config/config.php';

$path=trim($_GET['url']??'','/');
$parts=$path===''?[]:explode('/',$path);
$action=$parts[0]??'home';
$GLOBALS['action']=$action;
$id=isset($parts[1])&&ctype_digit($parts[1])?(int)$parts[1]:null;
$sub=$parts[2]??null;
$isDonatelloSync = ($path === 'payment/donatello-sync');
// Routes with a nested resource id, e.g. admin/teacher/2.
$nestedId=isset($parts[2])&&ctype_digit($parts[2])?(int)$parts[2]:null;

try {
    // Resolve the user inside the application exception boundary. On shared
    // hosting a missing/incorrect .env or unavailable MySQL service otherwise
    // throws before the router can display a useful diagnostic.
    $u = me();

    /* ---------- Shared local image upload for existing editor fields ---------- */
    if ($action === 'image-upload') {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['ok'=>false,'error'=>'Для завантаження потрібен POST-запит.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        try {
            // This endpoint is consumed by fetch(); never redirect it to the HTML login page.
            $uploadUser = $u;
            if (!$uploadUser) {
                http_response_code(401);
                echo json_encode(['ok'=>false,'error'=>'Сесія користувача завершилася. Увійдіть знову та повторіть завантаження.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            if (!hash_equals(csrf(), (string)($_POST['csrf'] ?? ''))) {
                $rawLimit = trim((string)ini_get('post_max_size'));
                $unit = strtolower(substr($rawLimit, -1));
                $limitBytes = (float)$rawLimit;
                if ($unit === 'g' || $unit === 'm' || $unit === 'k') $limitBytes *= 1024;
                if ($unit === 'g' || $unit === 'm') $limitBytes *= 1024;
                if ($unit === 'g') $limitBytes *= 1024;
                if ($limitBytes > 0 && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $limitBytes) {
                    throw new QuizSpaceUploadException('Запит перевищує post_max_size на хостингу ('.($rawLimit ?: 'невідомо').'). Зменште зображення або налаштуйте ліміт PHP.');
                }
                http_response_code(419);
                echo json_encode(['ok'=>false,'csrf'=>csrf(),'error'=>'CSRF_TOKEN_EXPIRED'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $savedImagePath = upload_image('image');
            if (!$savedImagePath) throw new QuizSpaceUploadException('Оберіть файл зображення на пристрої.');
            $token = store_pending_image_upload($savedImagePath, (int)$uploadUser['id']);
            $absolute = __DIR__.'/'.$savedImagePath;
            $mime = function_exists('finfo_open') && is_file($absolute) ? (new finfo(FILEINFO_MIME_TYPE))->file($absolute) : '';
            echo json_encode([
                'ok'=>true, 'id'=>basename($savedImagePath), 'token'=>$token, 'path'=>$savedImagePath, 'url'=>asset_url($savedImagePath),
                'mime'=>(string)$mime, 'size'=>(int)(is_file($absolute) ? filesize($absolute) : 0)
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        } catch (Throwable $uploadError) {
            $status = $uploadError instanceof QuizSpaceUploadException ? 422 : 400;
            if (str_contains(strtolower($uploadError->getMessage()), 'post_max_size')) $status = 413;
            http_response_code($status);
            quizspace_log_failure('image-upload', $uploadError, ['stage'=>'receive_validate_store']);
            echo json_encode(['ok'=>false,'error'=>$uploadError->getMessage()], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    /* ---------- Authenticated image-upload environment diagnostics ---------- */
    if ($action === 'image-upload-diagnostic') {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            http_response_code(405);
            echo json_encode(['ok'=>false,'error'=>'Для диагностики используется GET.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if (!$u || !in_array((string)($u['role'] ?? ''), ['teacher','admin'], true)) {
            http_response_code(403);
            echo json_encode(['ok'=>false,'error'=>'Діагностика доступна лише авторизованому вчителю або адміністратору.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $parseIniBytes = static function ($value): int {
            $value=trim((string)$value);if($value===''||$value==='0')return 0;
            $unit=strtolower(substr($value,-1));$number=(float)$value;
            if($unit==='g'||$unit==='m'||$unit==='k')$number*=1024;
            if($unit==='g'||$unit==='m')$number*=1024;
            if($unit==='g')$number*=1024;
            return (int)$number;
        };
        $uploadRoot=__DIR__.'/public/uploads';
        $backgroundRoot=$uploadRoot.'/backgrounds';
        $tmpConfigured=trim((string)ini_get('upload_tmp_dir'));
        $tmpEffective=$tmpConfigured!==''?$tmpConfigured:sys_get_temp_dir();
        $uploadLimit=$parseIniBytes(ini_get('upload_max_filesize'));
        $postLimit=$parseIniBytes(ini_get('post_max_size'));
        $safeMax=8*1024*1024;
        if($uploadLimit>0)$safeMax=min($safeMax,$uploadLimit);
        if($postLimit>0)$safeMax=min($safeMax,max(1,$postLimit-128*1024));
        $dirInfo=static function(string $path):array{return ['exists'=>is_dir($path),'writable'=>is_dir($path)&&is_writable($path),'script_protection'=>is_file(rtrim($path, DIRECTORY_SEPARATOR).'/.htaccess')];};
        echo json_encode([
            'ok'=>true,
            'php_version'=>PHP_VERSION,
            'file_uploads'=>filter_var(ini_get('file_uploads'),FILTER_VALIDATE_BOOLEAN),
            'upload_max_filesize'=>ini_get('upload_max_filesize'),
            'post_max_size'=>ini_get('post_max_size'),
            'max_file_uploads'=>(int)ini_get('max_file_uploads'),
            'max_advertised_image_bytes'=>$safeMax,
            'upload_tmp_dir_configured'=>$tmpConfigured!=='',
            'upload_tmp_dir_writable'=>is_dir($tmpEffective)&&is_writable($tmpEffective),
            'open_basedir_enabled'=>trim((string)ini_get('open_basedir'))!=='',
            'getimagesize_available'=>function_exists('getimagesize'),
            'finfo_available'=>class_exists('finfo'),
            'upload_directories'=>[
                'public_uploads'=>$dirInfo($uploadRoot),
                'backgrounds'=>$dirInfo($backgroundRoot),
            ],
        ],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        exit;
    }

    /* ---------- Donatello payment reconciliation ---------- */
    if ($isDonatelloSync && $_SERVER['REQUEST_METHOD']==='POST') {
        $u=require_login();
        if (($u['role'] ?? '') !== 'teacher') { http_response_code(403); exit('Forbidden'); }
        ensure_premium_columns();
        $activated=donatello_sync_user((int)$u['id']);
        $fresh=db()->prepare('SELECT * FROM users WHERE id=? LIMIT 1');
        $fresh->execute([(int)$u['id']]);
        $state=$fresh->fetch() ?: [];
        $payment=db()->prepare('SELECT status FROM donatello_payments WHERE user_id=? ORDER BY id DESC LIMIT 1');
        $payment->execute([(int)$u['id']]);
        $paymentStatus=$payment->fetchColumn();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok'=>true,
            'activated'=>$activated,
            'is_premium'=>premium_active($state),
            'payment_paid'=>$paymentStatus==='paid',
            'subscription_expires_at'=>$state['subscription_expires_at']??null
        ],JSON_UNESCAPED_UNICODE);
        exit;
    }

    /* ---------- Google / Facebook sign-in and deferred role selection ---------- */
    if ($action === 'oauth-start') {
        $provider = strtolower((string)($parts[1] ?? ''));
        try {
            $config = quizspace_oauth_provider_config($provider);
            $state = bin2hex(random_bytes(32));
            $verifier = bin2hex(random_bytes(32));
            $_SESSION['qs_oauth_' . $provider] = [
                'state'=>$state,
                'verifier'=>$verifier,
                'created_at'=>time(),
                'link_user_id'=>$u ? (int)$u['id'] : 0,
                'return_to'=>(string)($_SESSION['after_login'] ?? ''),
            ];
            $redirectUri = quizspace_oauth_redirect_uri($provider);
            if ($provider === 'google') {
                $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
                $params = [
                    'client_id'=>$config['client_id'], 'redirect_uri'=>$redirectUri,
                    'response_type'=>'code', 'scope'=>'openid email profile',
                    'state'=>$state, 'code_challenge'=>$challenge,
                    'code_challenge_method'=>'S256', 'include_granted_scopes'=>'true',
                    'prompt'=>'select_account'
                ];
                header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986));
                exit;
            }
            $params = [
                'client_id'=>$config['client_id'], 'redirect_uri'=>$redirectUri,
                'response_type'=>'code', 'scope'=>'public_profile,email', 'state'=>$state
            ];
            $dialog = 'https://www.facebook.com/' . $config['graph_version'] . '/dialog/oauth?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
            header('Location: ' . $dialog);
            exit;
        } catch (Throwable $oauthStartError) {
            flash($oauthStartError->getMessage());
            redirect($u ? 'home' : 'login');
        }
    }

    if ($action === 'oauth-callback') {
        $provider = strtolower((string)($parts[1] ?? ''));
        $sessionKey = 'qs_oauth_' . $provider;
        $pendingState = $_SESSION[$sessionKey] ?? null;
        unset($_SESSION[$sessionKey]); // state is single-use even when the callback fails
        try {
            if (!in_array($provider, ['google','facebook'], true)) throw new RuntimeException('Невідомий OAuth-провайдер.');
            if (isset($_GET['error'])) throw new RuntimeException('Ви скасували вхід через ' . ($provider === 'google' ? 'Google' : 'Facebook') . '.');
            $state = (string)($_GET['state'] ?? '');
            if (!is_array($pendingState) || empty($pendingState['state']) || !hash_equals((string)$pendingState['state'], $state)
                || time() - (int)($pendingState['created_at'] ?? 0) > 600) {
                throw new RuntimeException('Сеанс авторизації завершився або не пройшов перевірку. Спробуйте ще раз.');
            }
            $code = trim((string)($_GET['code'] ?? ''));
            if ($code === '' || strlen($code) > 4096) throw new RuntimeException('OAuth-провайдер не повернув код авторизації.');
            $config = quizspace_oauth_provider_config($provider);
            $redirectUri = quizspace_oauth_redirect_uri($provider);

            if ($provider === 'google') {
                $token = quizspace_oauth_http('https://oauth2.googleapis.com/token', 'POST', [
                    'code'=>$code, 'client_id'=>$config['client_id'], 'client_secret'=>$config['client_secret'],
                    'redirect_uri'=>$redirectUri, 'grant_type'=>'authorization_code',
                    'code_verifier'=>(string)$pendingState['verifier']
                ]);
                $accessToken = (string)($token['access_token'] ?? '');
                if ($accessToken === '') throw new RuntimeException('Google не повернув access token.');
                $profile = quizspace_oauth_http('https://openidconnect.googleapis.com/v1/userinfo', 'GET', [], $accessToken);
                $providerUserId = trim((string)($profile['sub'] ?? ''));
                $email = strtolower(trim((string)($profile['email'] ?? '')));
                $emailVerified = filter_var($profile['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $displayName = trim((string)($profile['name'] ?? ''));
                if (!$emailVerified) throw new RuntimeException('Google не підтвердив адресу електронної пошти.');
            } else {
                $version = $config['graph_version'];
                $token = quizspace_oauth_http('https://graph.facebook.com/' . $version . '/oauth/access_token', 'GET', [
                    'client_id'=>$config['client_id'], 'client_secret'=>$config['client_secret'],
                    'redirect_uri'=>$redirectUri, 'code'=>$code
                ]);
                $accessToken = (string)($token['access_token'] ?? '');
                if ($accessToken === '') throw new RuntimeException('Facebook не повернув access token.');
                $profile = quizspace_oauth_http('https://graph.facebook.com/' . $version . '/me', 'GET', ['fields'=>'id,name,email'], $accessToken);
                $providerUserId = trim((string)($profile['id'] ?? ''));
                $email = strtolower(trim((string)($profile['email'] ?? '')));
                $displayName = trim((string)($profile['name'] ?? ''));
            }

            if ($providerUserId === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException($provider === 'facebook'
                    ? 'Facebook не передав email. Перевірте дозвіл email у налаштуваннях Facebook Login та повторіть вхід.'
                    : 'Провайдер не повернув коректні дані профілю.');
            }
            $displayName = preg_replace('/[\\x00-\\x1F\\x7F]/u', '', $displayName) ?? $displayName;
            if (function_exists('mb_substr')) $displayName = mb_substr($displayName, 0, 150, 'UTF-8');
            else $displayName = substr($displayName, 0, 150);
            if ($displayName === '') $displayName = strstr($email, '@', true) ?: 'QuizSpace User';

            ensure_oauth_accounts_schema();
            $linked = db()->prepare('SELECT u.* FROM oauth_accounts oa JOIN users u ON u.id=oa.user_id WHERE oa.provider=? AND oa.provider_user_id=? LIMIT 1');
            $linked->execute([$provider, $providerUserId]);
            $linkedUser = $linked->fetch();

            // An OAuth flow started from an authenticated profile is a linking flow,
            // never a login flow. Check this before standard provider-account login.
            $linkUserId = (int)($pendingState['link_user_id'] ?? 0);
            if ($linkUserId > 0) {
                if ($linkedUser && (int)$linkedUser['id'] !== $linkUserId) {
                    throw new RuntimeException('Цей Google/Facebook профіль уже прив’язаний до іншого облікового запису QuizSpace.');
                }
                if ($linkedUser && (int)$linkedUser['id'] === $linkUserId) {
                    flash('Цей соціальний профіль уже прив’язаний до вашого облікового запису.');
                    redirect('home');
                }
                $ownerQ = db()->prepare('SELECT id,email FROM users WHERE id=? LIMIT 1');
                $ownerQ->execute([$linkUserId]);
                $owner = $ownerQ->fetch();
                if (!$owner || strtolower((string)$owner['email']) !== $email) {
                    throw new RuntimeException('Для прив’язки соціального входу адреса email має збігатися з email поточного облікового запису QuizSpace.');
                }
                try {
                    db()->prepare('INSERT INTO oauth_accounts(user_id,provider,provider_user_id,provider_email) VALUES(?,?,?,?)')->execute([$linkUserId,$provider,$providerUserId,$email]);
                } catch (PDOException $linkError) {
                    throw new RuntimeException('Цей Google/Facebook профіль уже прив’язаний до іншого облікового запису або для цього облікового запису вже налаштований такий провайдер.');
                }
                flash('Соціальний вхід успішно прив’язано до вашого облікового запису.');
                redirect('home');
            }

            if ($linkedUser) {
                $after = (string)($pendingState['return_to'] ?? '');
                quizspace_oauth_complete_login($linkedUser, $after);
            }

            $existingEmail = db()->prepare('SELECT id FROM users WHERE email=? LIMIT 1');
            $existingEmail->execute([$email]);
            if ($existingEmail->fetchColumn()) {
                $_SESSION['qs_oauth_pending_link'] = [
                    'provider'=>$provider, 'provider_user_id'=>$providerUserId,
                    'email'=>$email, 'name'=>$displayName, 'expires_at'=>time()+600,
                    'return_to'=>(string)($pendingState['return_to'] ?? '')
                ];
                redirect('oauth-link');
            }

            $_SESSION['qs_oauth_pending'] = [
                'provider'=>$provider, 'provider_user_id'=>$providerUserId,
                'email'=>$email, 'name'=>$displayName,
                'expires_at'=>time()+600,
                'return_to'=>(string)($pendingState['return_to'] ?? '')
            ];
            redirect('oauth-finish');
        } catch (Throwable $oauthCallbackError) {
            quizspace_log_failure('oauth-callback-' . ($provider ?: 'unknown'), $oauthCallbackError, ['stage'=>'provider_callback']);
            flash($oauthCallbackError->getMessage());
            redirect('login');
        }
    }

    if ($action === 'oauth-finish') {
        $pending = $_SESSION['qs_oauth_pending'] ?? null;
        if (!is_array($pending) || (int)($pending['expires_at'] ?? 0) < time()) {
            unset($_SESSION['qs_oauth_pending']);
            flash('Час реєстрації через соціальну мережу минув. Розпочніть вхід ще раз.');
            redirect('register');
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            check_csrf();
            $role = (string)($_POST['role'] ?? '');
            if (!in_array($role, ['student','teacher'], true)) {
                flash('Оберіть тип облікового запису.');
            } else {
                ensure_oauth_accounts_schema();
                $pdo = db();
                try {
                    $pdo->beginTransaction();
                    $existing = $pdo->prepare('SELECT id FROM users WHERE email=? LIMIT 1');
                    $existing->execute([(string)$pending['email']]);
                    if ($existing->fetchColumn()) {
                        $pdo->rollBack();
                        $_SESSION['qs_oauth_pending_link'] = $pending;
                        unset($_SESSION['qs_oauth_pending']);
                        redirect('oauth-link');
                    }
                    // Existing register schema requires a password_hash. Generate an unknown
                    // random secret; OAuth remains the normal login method, and password reset
                    // can be used later if the owner wants to create a local password.
                    $generatedPassword = bin2hex(random_bytes(32));
                    $pdo->prepare('INSERT INTO users(name,email,password_hash,role) VALUES(?,?,?,?)')->execute([
                        (string)$pending['name'], (string)$pending['email'], password_hash($generatedPassword, PASSWORD_DEFAULT), $role
                    ]);
                    $newUserId = (int)$pdo->lastInsertId();
                    $pdo->prepare('INSERT INTO oauth_accounts(user_id,provider,provider_user_id,provider_email) VALUES(?,?,?,?)')->execute([
                        $newUserId, (string)$pending['provider'], (string)$pending['provider_user_id'], (string)$pending['email']
                    ]);
                    $pdo->commit();
                    unset($_SESSION['qs_oauth_pending'], $_SESSION['qs_oauth_pending_link']);
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = $newUserId;
                    // The provider has just authenticated this browser; trust it as the first device.
                    try { remember_device($newUserId); }
                    catch (Throwable $deviceRememberError) { quizspace_log_failure('oauth-remember-device', $deviceRememberError, ['stage'=>'first_social_device']); }
                    $after = (string)($pending['return_to'] ?? '');
                    if ($after !== '' && preg_match('~^[A-Za-z0-9/_-]+$~', $after)) redirect($after);
                    redirect('home');
                } catch (Throwable $createOAuthUserError) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    quizspace_log_failure('oauth-register', $createOAuthUserError, ['stage'=>'create_social_user']);
                    flash('Не вдалося завершити реєстрацію. Можливо, цей email уже використовується. Спробуйте увійти або повторити спробу.');
                }
            }
        }
        view('auth/oauth-role', ['oauthProfile'=>$pending]); exit;
    }

    if ($action === 'oauth-link') {
        $pending = $_SESSION['qs_oauth_pending_link'] ?? null;
        if (!is_array($pending) || (int)($pending['expires_at'] ?? 0) < time()) {
            unset($_SESSION['qs_oauth_pending_link']);
            flash('Час прив’язки входу минув. Розпочніть авторизацію ще раз.');
            redirect('login');
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            check_csrf();
            $email = strtolower(trim((string)($pending['email'] ?? '')));
            $q = db()->prepare('SELECT * FROM users WHERE email=? LIMIT 1');
            $q->execute([$email]);
            $existingUser = $q->fetch();
            if ($existingUser && login_locked((int)$existingUser['id'])) {
                flash('Забагато невдалих спроб. Спробуйте ще раз через 15 хвилин.');
            } elseif (!$existingUser || !password_verify((string)($_POST['password'] ?? ''), (string)($existingUser['password_hash'] ?? ''))) {
                record_login_attempt($existingUser ? (int)$existingUser['id'] : null, false);
                flash('Пароль існуючого облікового запису неправильний.');
            } else {
                try {
                    ensure_oauth_accounts_schema();
                    db()->prepare('INSERT INTO oauth_accounts(user_id,provider,provider_user_id,provider_email) VALUES(?,?,?,?)')->execute([
                        (int)$existingUser['id'], (string)$pending['provider'], (string)$pending['provider_user_id'], $email
                    ]);
                    unset($_SESSION['qs_oauth_pending_link']);
                    flash('Соціальний вхід прив’язано. Вашу попередню роль збережено.');
                    quizspace_oauth_complete_login($existingUser, (string)($pending['return_to'] ?? ''));
                } catch (Throwable $linkOAuthError) {
                    quizspace_log_failure('oauth-link', $linkOAuthError, ['stage'=>'link_existing_account']);
                    flash('Не вдалося прив’язати профіль. Можливо, цей провайдер уже пов’язаний з іншим акаунтом.');
                }
            }
        }
        view('auth/oauth-link', ['oauthProfile'=>$pending]); exit;
    }

    if ($action==='logout') {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool)$params['secure'], (bool)$params['httponly']);
        }
        session_destroy();
        redirect('login');
    }

    if (in_array($action,['login','register','forgot','reset'],true)) {
        if ($action==='login') {
            if ($_SERVER['REQUEST_METHOD']==='POST') {
                check_csrf();
                $s=db()->prepare('SELECT * FROM users WHERE email=? LIMIT 1');
                $s->execute([strtolower(trim($_POST['email']??''))]);
                $u=$s->fetch();
                if ($u && login_locked((int)$u['id'])) {
                    flash('Слишком много попыток. Попробуйте снова через 15 минут.');
                } elseif (!$u || !password_verify($_POST['password']??'',$u['password_hash'])) {
                    record_login_attempt($u['id']??null,false);
                    flash('Неверный email или пароль.');
                } else {
                    record_login_attempt((int)$u['id'],true);
                    if (known_device((int)$u['id'])) {
                        session_regenerate_id(true); $_SESSION['user_id']=$u['id'];
                        $afterLogin=(string)($_SESSION['after_login']??''); unset($_SESSION['after_login']);
                        if($afterLogin!=='' && preg_match('~^[A-Za-z0-9/_-]+$~',$afterLogin)) redirect($afterLogin);
                        redirect('home');
                    }
                    $code=(string)random_int(100000,999999);
                    db()->prepare('INSERT INTO login_codes(user_id,code_hash,expires_at) VALUES(?,?,DATE_ADD(NOW(),INTERVAL 10 MINUTE))')->execute([$u['id'],password_hash($code,PASSWORD_DEFAULT)]);
                    $_SESSION['pending_2fa_user']=(int)$u['id'];
                    $sent=send_login_code($u['email'],$code);
                    $_SESSION['dev_2fa_code']=null;
                    redirect('verify-device');
                }
            }
            view('auth/login'); exit;
        }
        if ($action==='register') {
            if ($_SERVER['REQUEST_METHOD']==='POST') {
                check_csrf();
                $name=trim($_POST['name']??''); $email=strtolower(trim($_POST['email']??'')); $pass=$_POST['password']??''; $role=$_POST['role']??'student';
                if (!$name || !filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($pass)<6 || !in_array($role,['student','teacher'],true)) flash('Введите имя, корректный email, выберите роль и задайте пароль от 6 символов.');
                else {
                    try {
                        db()->prepare('INSERT INTO users(name,email,password_hash,role) VALUES(?,?,?,?)')->execute([$name,$email,password_hash($pass,PASSWORD_DEFAULT),$role]);
                        flash('Регистрация завершена. Теперь войдите.'); redirect('login');
                    } catch(Throwable $e) { flash('Этот email уже зарегистрирован.'); }
                }
            }
            view('auth/register'); exit;
        }
        if ($action==='forgot') {
            if ($_SERVER['REQUEST_METHOD']==='POST') {
                check_csrf();
                $email=strtolower(trim($_POST['email']??''));
                $s=db()->prepare('SELECT id,email FROM users WHERE email=? LIMIT 1'); $s->execute([$email]); $u=$s->fetch();
                if ($u) {
                    db()->prepare('UPDATE password_resets SET used_at=NOW() WHERE user_id=? AND used_at IS NULL')->execute([$u['id']]);
                    $code=(string)random_int(100000,999999);
                    db()->prepare('INSERT INTO password_resets(user_id,code_hash,expires_at) VALUES(?,?,DATE_ADD(NOW(),INTERVAL 10 MINUTE))')->execute([$u['id'],password_hash($code,PASSWORD_DEFAULT)]);
                    $_SESSION['reset_email']=$u['email'];
                    $sent=send_reset_code($u['email'],$code);
                    $_SESSION['dev_reset_code']=null;
                    if (!$sent) {
                        db()->prepare('UPDATE password_resets SET used_at=NOW() WHERE user_id=? AND used_at IS NULL')->execute([$u['id']]);
                        unset($_SESSION['reset_email']);
                        flash('Не удалось отправить код восстановления. Пароль не изменён. Проверьте SMTP_HOST, SMTP_PORT, SMTP_USER, SMTP_PASS и журнал storage/mail.log, затем запросите код повторно.');
                        redirect('forgot');
                    }
                    flash('Код отправлен на email. Он действует 10 минут.');
                    redirect('reset');
                }
                flash('Если такой email существует, инструкция будет отправлена.');
            }
            view('auth/forgot'); exit;
        }
        if ($action==='reset') {
            if ($_SERVER['REQUEST_METHOD']==='POST') {
                check_csrf();
                $email=$_SESSION['reset_email']??'';
                $s=db()->prepare('SELECT u.id AS user_id,pr.id AS reset_id,pr.user_id,pr.code_hash,pr.expires_at,pr.used_at FROM users u JOIN password_resets pr ON pr.user_id=u.id WHERE u.email=? AND pr.used_at IS NULL AND pr.expires_at>NOW() ORDER BY pr.id DESC LIMIT 1');
                $s->execute([$email]); $r=$s->fetch();
                if ($r && preg_match('/^\d{6}$/', (string)($_POST['code']??'')) && password_verify((string)$_POST['code'],$r['code_hash']) && strlen((string)($_POST['password']??''))>=6) {
                    db()->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash((string)$_POST['password'],PASSWORD_DEFAULT),(int)$r['user_id']]);
                    db()->prepare('UPDATE password_resets SET used_at=NOW() WHERE id=?')->execute([(int)$r['reset_id']]);
                    unset($_SESSION['reset_email'],$_SESSION['dev_reset_code']);
                    flash('Пароль изменён.'); redirect('login');
                }
                flash('Неверный или просроченный код.');
            }
            view('auth/reset',['dev_code'=>$_SESSION['dev_reset_code']??null]); exit;
        }
    }


    if ($action==='verify-device') {
        $pending=(int)($_SESSION['pending_2fa_user']??0);
        if (!$pending) redirect('login');
        if ($_SERVER['REQUEST_METHOD']==='POST') {
            check_csrf();
            $q=db()->prepare('SELECT * FROM login_codes WHERE user_id=? AND used_at IS NULL AND expires_at>NOW() ORDER BY id DESC LIMIT 1');
            $q->execute([$pending]); $r=$q->fetch();
            if ($r && password_verify($_POST['code']??'',$r['code_hash'])) {
                db()->prepare('UPDATE login_codes SET used_at=NOW() WHERE id=?')->execute([$r['id']]);
                remember_device($pending);
                session_regenerate_id(true); $_SESSION['user_id']=$pending; unset($_SESSION['pending_2fa_user'],$_SESSION['dev_2fa_code']);
                $afterLogin=(string)($_SESSION['after_login']??''); unset($_SESSION['after_login']);
                flash('Новое устройство подтверждено.');
                if($afterLogin!=='' && preg_match('~^[A-Za-z0-9/_-]+$~',$afterLogin)) redirect($afterLogin);
                redirect('home');
            }
            flash('Неверный или просроченный код.');
        }
        view('auth/verify-device',['dev_code'=>$_SESSION['dev_2fa_code']??null]); exit;
    }

    if ($action==='home' && empty($_SESSION['user_id'])) {
        view('public/home',['me'=>null]); exit;
    }

    /* ---------- Persisted per-user interface preferences ---------- */
    if (in_array($action, ['user-settings-save','user-background-upload','user-background-remove','user-background-set-url'], true)) {
        $settingsUser = require_login();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok'=>false,'error'=>'Для цієї дії потрібен POST-запит.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        header('Content-Type: application/json; charset=utf-8');
        // PHP discards both $_POST and $_FILES when CONTENT_LENGTH exceeds post_max_size.
        // Detect this before CSRF validation so the browser receives a useful JSON error.
        $iniBytes = static function ($value): int {
            $value = trim((string)$value);
            if ($value === '') return 0;
            $unit = strtolower(substr($value, -1));
            $number = (float)$value;
            if ($unit === 'g') $number *= 1024;
            if ($unit === 'g' || $unit === 'm') $number *= 1024;
            if ($unit === 'g' || $unit === 'm' || $unit === 'k') $number *= 1024;
            return (int)$number;
        };
        if ($action === 'user-background-upload') {
            $postLimit = $iniBytes(ini_get('post_max_size'));
            $contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
            if ($postLimit > 0 && $contentLength > $postLimit) {
                http_response_code(413);
                echo json_encode(['ok'=>false,'error'=>'Запит перевищує post_max_size на хостингу ('.ini_get('post_max_size').'). Зменште зображення або попросіть хостинг збільшити ліміт.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }
        if (!hash_equals((string)($_SESSION['csrf'] ?? ''), (string)($_POST['csrf'] ?? ''))) {
            http_response_code(419);
            echo json_encode(['ok'=>false,'csrf'=>csrf(),'error'=>'Сесія або CSRF-токен застаріли. Повторюємо запит із новим токеном.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        try {
            ensure_user_preferences_schema();
            if ($action === 'user-settings-save') {
                $allowed = [
                    'theme' => static fn($v) => in_array($v, ['light','dark','auto','image'], true),
                    'language' => static fn($v) => in_array($v, ['uk','ru','en'], true),
                    'accent' => static fn($v) => (bool)preg_match('/^#[0-9a-f]{6}$/i', $v),
                    'background_size' => static fn($v) => in_array($v, ['cover','contain','repeat'], true),
                    'background_position' => static fn($v) => in_array($v, ['center center','center top','center bottom','left center','right center'], true),
                ];
                $saved = [];
                foreach ($allowed as $key => $validator) {
                    if (!array_key_exists($key, $_POST)) continue;
                    $value = trim((string)$_POST[$key]);
                    if (!$validator($value)) throw new RuntimeException('Некоректне значення налаштування: '.$key);
                    save_user_preference((int)$settingsUser['id'], $key, $value);
                    $saved[] = $key;
                }
                if (array_key_exists('background_overlay', $_POST)) {
                    $overlay = max(0, min(0.85, (float)$_POST['background_overlay']));
                    save_user_preference((int)$settingsUser['id'], 'background_overlay', (string)$overlay);
                    $saved[] = 'background_overlay';
                }
                echo json_encode(['ok'=>true,'saved'=>$saved], JSON_UNESCAPED_UNICODE);
                exit;
            }
            if ($action === 'user-background-set-url') {
                $remoteUrl = trim((string)($_POST['background_url'] ?? ''));
                if (!filter_var($remoteUrl, FILTER_VALIDATE_URL) || !is_safe_remote_image_url($remoteUrl)) {
                    throw new RuntimeException('Вставте пряме посилання на зображення з HTTPS (не сторінку сайту).');
                }
                $size = (string)($_POST['background_size'] ?? 'cover');
                $position = (string)($_POST['background_position'] ?? 'center center');
                if (!in_array($size, ['cover', 'contain', 'repeat'], true)) $size = 'cover';
                if (!in_array($position, ['center center','center top','center bottom','left center','right center'], true)) $position = 'center center';
                $overlay = max(0, min(0.85, (float)($_POST['background_overlay'] ?? 0.32)));
                $attributionRaw = (string)($_POST['background_attribution'] ?? '');
                $attributionData = $attributionRaw !== '' ? json_decode($attributionRaw, true) : [];
                if (!is_array($attributionData)) $attributionData = [];
                $attribution = [
                    'title' => mb_substr(trim((string)($attributionData['title'] ?? '')), 0, 500),
                    'page_url' => filter_var((string)($attributionData['page_url'] ?? ''), FILTER_VALIDATE_URL) ? (string)$attributionData['page_url'] : '',
                    'artist' => mb_substr(trim((string)($attributionData['artist'] ?? '')), 0, 1000),
                    'credit' => mb_substr(trim((string)($attributionData['credit'] ?? '')), 0, 1000),
                    'license' => mb_substr(trim((string)($attributionData['license'] ?? '')), 0, 300),
                    'license_url' => filter_var((string)($attributionData['license_url'] ?? ''), FILTER_VALIDATE_URL) ? (string)$attributionData['license_url'] : '',
                ];
                $attributionJson = json_encode($attribution, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if ($attributionJson === false) $attributionJson = '';
                $prefs = user_preferences($settingsUser);
                save_user_preference((int)$settingsUser['id'], 'background_path', $remoteUrl);
                save_user_preference((int)$settingsUser['id'], 'theme', 'image');
                save_user_preference((int)$settingsUser['id'], 'background_size', $size);
                save_user_preference((int)$settingsUser['id'], 'background_position', $position);
                save_user_preference((int)$settingsUser['id'], 'background_overlay', (string)$overlay);
                save_user_preference((int)$settingsUser['id'], 'background_attribution', $attributionJson);
                $old = (string)($prefs['background_path'] ?? '');
                if ($old !== '') remove_background_file_if_unused($old);
                echo json_encode(['ok'=>true,'path'=>$remoteUrl], JSON_UNESCAPED_UNICODE);
                exit;
            }
            if ($action === 'user-background-upload') {
                // Use the same validated upload pipeline as question images.
                // It verifies MIME and dimensions, generates a random filename,
                // and tries both supported upload directories on shared hosting.
                $newPath = upload_image('background_file');
                if (!$newPath) throw new QuizSpaceUploadException('Оберіть файл фонового зображення.');
                $absoluteFile = __DIR__.'/'.$newPath;
                try {
                    $prefs = user_preferences($settingsUser);
                    save_user_preference((int)$settingsUser['id'], 'background_path', $newPath);
                    save_user_preference((int)$settingsUser['id'], 'theme', 'image');
                    save_user_preference((int)$settingsUser['id'], 'background_attribution', '');
                    $size = (string)($_POST['background_size'] ?? 'cover');
                    $position = (string)($_POST['background_position'] ?? 'center center');
                    if (!in_array($size, ['cover','contain','repeat'], true)) $size = 'cover';
                    if (!in_array($position, ['center center','center top','center bottom','left center','right center'], true)) $position = 'center center';
                    $overlay = max(0, min(0.85, (float)($_POST['background_overlay'] ?? 0.32)));
                    save_user_preference((int)$settingsUser['id'], 'background_size', $size);
                    save_user_preference((int)$settingsUser['id'], 'background_position', $position);
                    save_user_preference((int)$settingsUser['id'], 'background_overlay', (string)$overlay);
                    if (!empty($prefs['background_path']) && (string)$prefs['background_path'] !== $newPath) {
                        remove_background_file_if_unused((string)$prefs['background_path']);
                    }
                } catch (Throwable $saveError) {
                    @unlink($absoluteFile);
                    throw $saveError;
                }
                echo json_encode(['ok'=>true,'path'=>$newPath,'url'=>asset_url($newPath),'size'=>(int)($_FILES['background_file']['size']??0)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }
            $prefs = user_preferences($settingsUser);
            $old = (string)($prefs['background_path'] ?? '');
            save_user_preference((int)$settingsUser['id'], 'background_path', '');
            save_user_preference((int)$settingsUser['id'], 'background_attribution', '');
            if (($prefs['theme'] ?? '') === 'image') save_user_preference((int)$settingsUser['id'], 'theme', 'auto');
            if ($old !== '') remove_background_file_if_unused($old);
            echo json_encode(['ok'=>true], JSON_UNESCAPED_UNICODE);
            exit;
        } catch (Throwable $settingsError) {
            http_response_code(400);
            echo json_encode(['ok'=>false,'error'=>$settingsError->getMessage()], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    /* ---------- QuizSpace Live: saved quizzes + launch sessions ---------- */
    if ((str_starts_with($action,'live-join') || str_starts_with($action,'live-player') || str_starts_with($action,'live-host') || str_starts_with($action,'live-quiz') || $action==='live-create' || $action==='live-launch')
        && !in_array($action, ['live-player-api', 'live-host-api', 'live-quiz', 'live-launch'], true)) {
        ensure_live_tables();
    }

    if ($action==='live-join' && $id===null && isset($parts[1])) {
        $code=strtoupper(trim($parts[1]));
        $s=db()->prepare("SELECT s.*,q.title,q.creator_id FROM live_sessions s JOIN live_quizzes q ON q.id=s.quiz_id WHERE s.game_code=? LIMIT 1"); $s->execute([$code]); $session=$s->fetch();
        if(!$session) { http_response_code(404); exit('Гру не знайдено'); }
        if($_SERVER['REQUEST_METHOD']==='POST'){
            check_csrf(); $nickname=trim((string)($_POST['nickname']??'')); $avatar=(string)($_POST['avatar']??'🦊');
            $validAvatars=['🦊','🐼','🐸','🐱','🐯','🦄','🐙','🐨','🐵','🦁','🐧','🐲'];
            if($nickname==='') flash('Введіть імʼя.');
            elseif(!in_array($avatar,$validAvatars,true)) flash('Оберіть фігурку.');
            elseif($session['status']==='finished') flash('Цю гру вже завершено.');
            else {
                $joiningDuringGame = ($session['status']==='running');
                $joinAfterQuestion = $joiningDuringGame ? (int)$session['current_question'] : null;
                $token=bin2hex(random_bytes(32));
                db()->prepare('INSERT INTO live_session_players(session_id,nickname,avatar,player_token,join_after_question) VALUES(?,?,?,?,?)')->execute([(int)$session['id'],mb_substr($nickname,0,30),$avatar,$token,$joinAfterQuestion]);
                $newPlayerId=(int)db()->lastInsertId();
                // Late joiners are balanced into a team even when the original lobby used manual assignment.
                // Existing players and their relay order are not modified.
                if(($session['team_mode']??'individual')==='teams'){
                    $pick=db()->prepare('SELECT t.id,COUNT(p.id) member_count FROM live_session_teams t LEFT JOIN live_session_players p ON p.team_id=t.id AND p.session_id=t.session_id WHERE t.session_id=? GROUP BY t.id ORDER BY member_count,t.sort_order,t.id LIMIT 1');
                    $pick->execute([(int)$session['id']]);$teamId=(int)($pick->fetchColumn()?:0);
                    if($teamId)db()->prepare('UPDATE live_session_players SET team_id=? WHERE id=? AND session_id=?')->execute([$teamId,$newPlayerId,(int)$session['id']]);
                }
                $_SESSION['live_player_id']=$newPlayerId; $_SESSION['live_player_token']=$token;
                live_set_player_reconnect_cookie((int)$session['id'],$token);
                if($joiningDuringGame) $_SESSION['live_join_notice']='Ви приєдналися під час гри. Почнете відповідати з наступного питання.';
                redirect('live-player/'.$session['id']);
            }
        }
        view('live-join',['game'=>$session,'me'=>null,'preferences'=>live_session_preferences($session)]); exit;
    }

    if ($action==='live-player' && $id) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        $s=db()->prepare("SELECT s.*,q.title,q.creator_id FROM live_sessions s JOIN live_quizzes q ON q.id=s.quiz_id WHERE s.id=?"); $s->execute([$id]); $session=$s->fetch();
        $player=$session?live_resolve_player((int)$id):null;
        if(!$session||!$player){http_response_code(403);exit('Спочатку приєднайтеся до гри.');}
        live_touch_player((int)$id,$player);
        view('live-player',['game'=>$session,'player'=>$player,'me'=>null,'preferences'=>live_session_preferences($session)]); exit;
    }

    if ($action==='live-player-api' && $id) {
        ensure_live_tables();
        header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        ensure_interaction_settings_schema();
        $s=db()->prepare("SELECT s.*,q.source_type AS source_type,q.interaction_settings_json AS interaction_settings_json FROM live_sessions s JOIN live_quizzes q ON q.id=s.quiz_id WHERE s.id=?");$s->execute([$id]);$session=$s->fetch();
        $player=$session?live_resolve_player((int)$id):null;
        if(!$session||!$player){http_response_code(403);echo json_encode(['error'=>'not_joined','rejoin'=>true]);exit;}
        if(in_array(strtolower((string)($session['source_type']??'')), ['qa','question_answer','question-answer'], true)) live_ensure_qa_choice_snapshot((int)$session['quiz_id']);
        $pid=(int)$player['id'];
        $isPlayerPost = $_SERVER['REQUEST_METHOD']==='POST';
        // Refresh/issue a CSRF token before releasing the session lock. A room token
        // in the HttpOnly cookie can restore a player after PHP session expiry; in
        // that case the page's embedded CSRF token is stale, so same-origin is also
        // required and the refreshed token is returned by the poll endpoint.
        $liveCsrf = csrf();
        if ($isPlayerPost && !hash_equals($liveCsrf, (string)($_POST['csrf'] ?? '')) && !live_player_same_origin_request()) {
            http_response_code(419);
            echo json_encode(['ok'=>false,'error'=>'Сесія оновлена. Повторіть дію.','csrf'=>$liveCsrf], JSON_UNESCAPED_UNICODE);
            exit;
        }
        // Release PHP's session lock while this frequently-polled endpoint reads/writes game data.
        if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
        live_touch_player((int)$id,$player);
        if($isPlayerPost){
            $qi=(int)$session['current_question'];$answerId=(int)($_POST['answer_id']??0);$givenText=trim((string)($_POST['answer']??''));
            if(($session['team_mode']??'individual')==='teams' && ($session['team_play_mode']??'parallel')==='relay'){
                $teamId=(int)($player['team_id']??0);
                if($teamId>0){$turnQ=db()->prepare('SELECT id,nickname FROM live_session_players WHERE session_id=? AND team_id=? ORDER BY joined_at,id');$turnQ->execute([$id,$teamId]);$teamMembers=$turnQ->fetchAll();$teamSize=count($teamMembers);$activeTurn=$teamSize?($qi%$teamSize):0;$activeMember=$teamMembers[$activeTurn]??null;
                    if($activeMember && (int)$activeMember['id']!==$pid){echo json_encode(['ok'=>false,'relay_wait'=>true,'active_nickname'=>$activeMember['nickname']],JSON_UNESCAPED_UNICODE);http_response_code(409);exit;}
                }
            }
            if($session['status']!=='running'||$qi<0||$session['question_started_at']===null||$session['intermission_until']!==null){http_response_code(409);echo json_encode(['ok'=>false,'expired'=>true,'error'=>'Раунд уже завершено. Очікуйте наступного питання.','points'=>0,'score'=>(int)$player['score']],JSON_UNESCAPED_UNICODE);exit;}
            $qs=db()->prepare("SELECT * FROM live_quiz_questions WHERE quiz_id=? ORDER BY sort_order,id LIMIT 1 OFFSET ?");$qs->execute([(int)$session['quiz_id'],$qi]);$question=$qs->fetch();
            if(!$question){http_response_code(404);echo json_encode(['ok'=>false,'error'=>'question_not_found']);exit;}
            $answerMode=(string)($question['answer_mode']??'choice');$answerCorrect=false;$answerText='';$correctText='';$answerAccuracy=0.0;$correctAnswerCount=0;$wrongAnswerCount=0;
            $gameAction=trim((string)($_POST['game_action']??''));
            // Older Live snapshots may contain a valid board payload while the
            // answer_mode column still says "choice" (for example after an early
            // generic editor save). Trust the distinctive payload shape and repair
            // the mode so both GET polling and player actions use the board engine.
            $postBoardPayload=json_decode((string)($question['payload_json']??''),true);
            if(is_array($postBoardPayload)){
                if(is_array($postBoardPayload['cards']??null))$answerMode='closed_cards';
                elseif(is_array($postBoardPayload['slots']??null))$answerMode='find_pairs';
                elseif(is_array($postBoardPayload['pairs']??null)&&$answerMode==='choice')$answerMode='matching';
            }
            if($answerMode!==(string)($question['answer_mode']??'choice')){
                db()->prepare('UPDATE live_quiz_questions SET answer_mode=? WHERE id=? AND quiz_id=?')->execute([$answerMode,(int)$question['id'],(int)$session['quiz_id']]);
            }
            // An interactive board is one continuous round, not a single-answer
            // question. Students who join after the host starts must still be able
            // to open its cards/find pairs/make matches; otherwise they would wait
            // forever for a next question that may not exist in this quiz.
            $isInteractiveBoard=in_array($answerMode,['find_pairs','closed_cards','matching'],true);
            if($player['join_after_question']!==null && $qi <= (int)$player['join_after_question'] && !$isInteractiveBoard){
                http_response_code(409);
                echo json_encode(['ok'=>false,'join_wait'=>true,'error'=>'Ви приєдналися під час гри. Наступне питання буде доступне для відповіді.'],JSON_UNESCAPED_UNICODE);
                exit;
            }
            if($gameAction!=='' && in_array($answerMode,['find_pairs','closed_cards','matching'],true)){
                $boardRemaining=(int)db()->query("SELECT GREATEST(0, {$question['time_limit']} - FLOOR(TIMESTAMPDIFF(MICROSECOND, '{$session['question_started_at']}', CURRENT_TIMESTAMP(6))/1000000))")->fetchColumn();
                if($boardRemaining<=0){http_response_code(409);echo json_encode(['ok'=>false,'expired'=>true,'error'=>'Час на виконання завдання завершився. Очікуйте наступного питання.','points'=>0,'score'=>(int)$player['score']],JSON_UNESCAPED_UNICODE);exit;}
                $boardPayload=json_decode((string)($question['payload_json']??''),true);if(!is_array($boardPayload))$boardPayload=[];
                $pdo=db();$pdo->beginTransaction();
                try{
                    $pdo->prepare("INSERT IGNORE INTO live_session_player_states(session_id,question_id,player_id,state_json) VALUES(?,?,?,'{}')")->execute([$id,$question['id'],$pid]);
                    $stateQ=$pdo->prepare('SELECT state_json FROM live_session_player_states WHERE session_id=? AND question_id=? AND player_id=? FOR UPDATE');$stateQ->execute([$id,$question['id'],$pid]);
                    $state=json_decode((string)($stateQ->fetchColumn()?:'{}'),true);if(!is_array($state))$state=[];
                    $delta=0;$awardInserted=false;$event=[];$apiError=null;$apiStatus=422;
                    if($answerMode==='find_pairs'){
                        $slots=is_array($boardPayload['slots']??null)?$boardPayload['slots']:[];$slotMap=[];foreach($slots as $slot)$slotMap[(string)($slot['id']??'')]=$slot;
                        $open=array_values(array_map('strval',(array)($state['open_slots']??[])));$matched=array_values(array_unique(array_map('strval',(array)($state['matched_pair_keys']??[]))));
                        if($gameAction==='find_pair_open'){
                            $slotId=trim((string)($_POST['card_id']??''));if(!isset($slotMap[$slotId]))$apiError='Картку не знайдено.';
                            elseif(!empty($state['complete']))$apiError='Усі пари вже знайдені.';
                            elseif(in_array($slotId,$open,true))$apiError='Ця картка вже відкрита.';
                            elseif(in_array((string)($slotMap[$slotId]['pair_key']??''),$matched,true))$apiError='Цю пару вже знайдено.';
                            elseif(count($open)>=2)$apiError='Закрийте попередню невірну пару.';
                            else{
                                $open[]=$slotId;
                                if(count($open)===2){$state['moves']=(int)($state['moves']??0)+1;$one=$slotMap[$open[0]];$two=$slotMap[$open[1]];$same=hash_equals((string)$one['pair_key'],(string)$two['pair_key']);
                                    if($same){$key=(string)$one['pair_key'];if(!in_array($key,$matched,true))$matched[]=$key;$open=[];$state['matched_pair_keys']=$matched;$delta=0;$event=['matched'=>true,'mismatch'=>false];
                                        $state['complete']=count($matched)>=(int)($boardPayload['pair_count']??0);
                                    }else{$state['mismatches']=(int)($state['mismatches']??0)+1;$state['mismatch_until']=time()+1;$event=['matched'=>false,'mismatch'=>true];}
                                }
                                $state['open_slots']=$open;
                            }
                        }elseif($gameAction==='find_pair_close'){
                            if(count($open)===2 && isset($state['mismatch_until']) && (int)$state['mismatch_until']<=time()){$state['open_slots']=[];unset($state['mismatch_until']);$open=[];$event=['closed'=>true];}
                            else $event=['closed'=>false];
                        }else $apiError='Невідома дія ігрового поля.';
                        $matchedSlots=[];foreach($slots as $slot){if(in_array((string)($slot['pair_key']??''),$matched,true))$matchedSlots[]=(string)$slot['id'];}
                        $event['board']=['open_slots'=>$state['open_slots']??[],'matched_slots'=>$matchedSlots,'moves'=>(int)($state['moves']??0),'found'=>count($matched),'total'=>(int)($boardPayload['pair_count']??0),'complete'=>!empty($state['complete'])];
                    }elseif($answerMode==='matching'){
                        if($gameAction!=='matching_save')$apiError='Невідома дія зіставлення.';
                        $boardPayload=live_ensure_matching_keys((int)$question['id'],$boardPayload);
                        $pairs=is_array($boardPayload['pairs']??null)?$boardPayload['pairs']:[];
                        $leftKeys=[];$rightKeys=[];
                        foreach($pairs as $pair){
                            $leftKey=(string)($pair['left_id']??'');$rightKey=(string)($pair['right_id']??'');
                            if($leftKey!==''&&$rightKey!==''){$leftKeys[$leftKey]=true;$rightKeys[$rightKey]=true;}
                        }
                        $submitted=json_decode((string)($_POST['mapping']??'{}'),true);
                        if(!is_array($submitted))$submitted=[];
                        $cleanMapping=[];$usedRight=[];
                        if($apiError===null){
                            foreach($submitted as $leftKey=>$rightKey){
                                $leftKey=(string)$leftKey;$rightKey=(string)$rightKey;
                                if(!isset($leftKeys[$leftKey])||!isset($rightKeys[$rightKey])||isset($usedRight[$rightKey])){$apiError='Некоректне зіставлення. Оновіть сторінку та спробуйте ще раз.';break;}
                                $cleanMapping[$leftKey]=$rightKey;$usedRight[$rightKey]=true;
                            }
                        }
                        if($apiError===null){
                            $state['mapping']=$cleanMapping;
                            $event['board']=['matched'=>count($cleanMapping),'total'=>count($pairs),'complete'=>count($cleanMapping)===count($pairs)];
                        }
                    }else{
                        $cards=live_order_closed_cards(live_normalize_closed_cards(is_array($boardPayload['cards']??null)?$boardPayload['cards']:[]),(int)$id,!empty($boardPayload['shuffle_cards']));
                        $cardMap=[];
                        $questionCardIds=[];
                        foreach($cards as $normalizedCard){
                            $normalizedId=(string)$normalizedCard['id'];
                            $cardMap[$normalizedId]=$normalizedCard;
                            if(in_array($normalizedCard['content_type'],['question','task'],true))$questionCardIds[]=$normalizedId;
                        }
                        $questionCount=count($questionCardIds);
                        $cardId=trim((string)($_POST['card_id']??''));
                        $opened=live_normalize_card_id_list($state['opened_cards']??[]);
                        $viewed=live_normalize_card_id_list($state['viewed_cards']??($state['opened_cards']??[]));
                        $answeredCards=is_array($state['answered_cards']??null)?$state['answered_cards']:[];
                        foreach($answeredCards as $savedId=>$savedAnswer){if(is_array($savedAnswer)){$savedId=(string)$savedId;if(!in_array($savedId,$viewed,true))$viewed[]=$savedId;}}

                        if(!isset($cardMap[$cardId])){
                            $apiError='Картку не знайдено. Оновіть сторінку та спробуйте ще раз.';
                        }elseif($gameAction==='open_closed_card'){
                            if(!in_array($cardId,$viewed,true))$viewed[]=$cardId;
                            if(!in_array($cardId,$opened,true))$opened[]=$cardId;
                            $state['viewed_cards']=array_values(array_unique($viewed));
                            $state['opened_cards']=array_values(array_unique($opened));
                            $card=$cardMap[$cardId];
                            $savedAnswer=$answeredCards[$cardId]??null;
                            $event['card']=[
                                'id'=>$cardId,
                                'card_number'=>(int)$card['card_number'],
                                'content_type'=>$card['content_type'],
                                'task_type'=>$card['task_type'],
                                'task_payload'=>$card['content_type']==='task'?$card['task_payload']:[],
                                'question_text'=>$card['question_text'],
                                'text_content'=>$card['text_content'],
                                'image_url'=>$card['image_path']!==''?asset_url($card['image_path']):null,
                                'audio_url'=>$card['audio_url']!==''?asset_url($card['audio_url']):null,
                                'options'=>$card['content_type']==='question'?$card['options']:[],
                                'answered'=>is_array($savedAnswer),
                            ];
                            if(is_array($savedAnswer)){
                                $event['already_answered']=true;
                                $event['card']['is_correct']=!empty($savedAnswer['is_correct']);
                                $event['card']['selected_index']=(int)($savedAnswer['answer_index']??-1);
                                $event['card']['correct_answer']=(string)($savedAnswer['correct_answer']??'');
                                $event['card']['answer_text']=(string)($savedAnswer['answer_text']??'');
                                $event['card']['points']=(int)($savedAnswer['points']??0);
                                $event['card']['is_correct']=!empty($savedAnswer['is_correct']);
                                $event['correct']=!empty($savedAnswer['is_correct']);
                                $event['points']=(int)($savedAnswer['points']??0);
                            }
                        }elseif($gameAction==='close_closed_card'){
                            $opened=array_values(array_filter($opened,static fn($value)=>!hash_equals((string)$value,$cardId)));
                            $state['opened_cards']=$opened;
                            $event=['closed'=>true];
                        }elseif($gameAction==='answer_closed_card'){
                            $card=$cardMap[$cardId];
                            if(!in_array($card['content_type'],['question','task'],true)){
                                $apiError='Ця картка містить інформацію, а не завдання для відповіді.';
                            }elseif(!in_array($cardId,$opened,true) && !in_array($cardId,$viewed,true)){
                                $apiError='Спочатку відкрийте картку.';
                            }elseif(isset($answeredCards[$cardId])){
                                $old=$answeredCards[$cardId];
                                $event=['already_answered'=>true,'correct'=>!empty($old['is_correct']),'points'=>(int)($old['points']??0),'card_points'=>(int)($old['points']??0),'correct_answer'=>(string)($old['correct_answer']??''),'answer_text'=>(string)($old['answer_text']??'')];
                            }else{
                                if($card['content_type']==='question'){
                                    $options=$card['options'];
                                    $answerIndex=(int)($_POST['answer_index']??-1);
                                    $correctIndex=(int)$card['correct_option_index'];
                                    if(!isset($options[$answerIndex])||!isset($options[$correctIndex])){
                                        $apiError='У картці не налаштовано правильний варіант відповіді. Перевірте її в редакторі.';
                                    }else{
                                        $isCorrect=$answerIndex===$correctIndex;
                                        $correctAnswer=(string)$options[$correctIndex];
                                        $answerText=(string)$options[$answerIndex];
                                    }
                                }else{
                                    $submittedTask=json_decode((string)($_POST['answer_payload']??'{}'),true);
                                    if(!is_array($submittedTask))$submittedTask=[];
                                    try{
                                        $checked=live_check_closed_card_task_answer($card,$submittedTask);
                                        $isCorrect=!empty($checked['is_correct']);
                                        $correctAnswer=(string)$checked['correct_answer'];
                                        $answerText=(string)$checked['answer_text'];
                                        $answerIndex=-1;
                                    }catch(Throwable $taskError){
                                        $apiError=$taskError->getMessage();
                                    }
                                }
                                if($apiError===null){
                                    // Split the configured round maximum across answer cards.
                                    // Each correct card earns its share immediately; the sum
                                    // can never exceed the existing Live points_correct value.
                                    $cardPoints=0;
                                    $cardPosition=array_search($cardId,$questionCardIds,true);
                                    if($isCorrect && $questionCount>0 && $cardPosition!==false){
                                        $maxBoardPoints=max(0,(int)($session['points_correct']??1000));
                                        $baseCardPoints=intdiv($maxBoardPoints,$questionCount);
                                        $remainderPoints=$maxBoardPoints%$questionCount;
                                        $cardMaximum=$baseCardPoints+($cardPosition<$remainderPoints?1:0);
                                        $cardPoints=live_score_for_accuracy($cardMaximum,1.0,(int)$question['time_limit'],(int)$boardRemaining,!empty($session['speed_bonus']));
                                    }
                                    $answeredCards[$cardId]=[
                                        'answer_index'=>(int)$answerIndex,
                                        'is_correct'=>(bool)$isCorrect,
                                        'points'=>$cardPoints,
                                        'correct_answer'=>(string)$correctAnswer,
                                        'answer_text'=>(string)$answerText,
                                        'answered_at'=>time(),
                                    ];
                                    $state['answered_cards']=$answeredCards;
                                    if($cardPoints>0){
                                        $state['points_earned']=(int)($state['points_earned']??0)+$cardPoints;
                                        $delta=$cardPoints;
                                        $awardInserted=true;
                                    }
                                    if(!in_array($cardId,$viewed,true))$viewed[]=$cardId;
                                    $state['viewed_cards']=array_values(array_unique($viewed));
                                    $event=['correct'=>(bool)$isCorrect,'points'=>$cardPoints,'card_points'=>$cardPoints,'correct_answer'=>(string)$correctAnswer,'answer_text'=>(string)$answerText];
                                }
                            }
                        }else{
                            $apiError='Невідома дія картки.';
                        }

                        $viewedCount=0;
                        $answeredCount=0;
                        foreach($cardMap as $validCardId=>$validCard){
                            if(in_array((string)$validCardId,$viewed,true))$viewedCount++;
                            if(in_array($validCard['content_type'],['question','task'],true) && isset($answeredCards[(string)$validCardId]) && is_array($answeredCards[(string)$validCardId]))$answeredCount++;
                        }
                        $event['board']=[
                            'opened_count'=>$viewedCount,
                            'answered_count'=>$answeredCount,
                            'question_count'=>$questionCount,
                            'total'=>count($cardMap),
                            'complete'=>count($cardMap)>0&&$viewedCount===count($cardMap)&&$answeredCount===$questionCount,
                        ];
                    }
                    if($apiError!==null){$pdo->rollBack();http_response_code($apiStatus);echo json_encode(['ok'=>false,'error'=>$apiError],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit;}
                    if(in_array($answerMode,['find_pairs','closed_cards'],true)&&!empty($event['board']['complete'])&&empty($state['result_recorded'])){
                        if($answerMode==='find_pairs'){$correctCount=(int)($event['board']['found']??0);$wrongCount=(int)($state['mismatches']??0);$accuracy=(int)($event['board']['total']??0)>0?$correctCount/(int)$event['board']['total']:0.0;$answerSummary='Знайдено пар: '.$correctCount.' / '.(int)($event['board']['total']??0).'; ходів: '.(int)($state['moves']??0);}
                        else{$questionCount=(int)($event['board']['question_count']??0);$correctCount=0;foreach($questionCardIds as $questionCardId){$cardAnswer=$answeredCards[$questionCardId]??null;if(is_array($cardAnswer)&&!empty($cardAnswer['is_correct']))$correctCount++;}$wrongCount=max(0,$questionCount-$correctCount);$accuracy=$questionCount>0?$correctCount/$questionCount:1.0;$answerSummary='Переглянуто карток: '.(int)($event['board']['opened_count']??0).'; правильних відповідей: '.$correctCount.' / '.$questionCount;}
                        $remainingForScore=max(0,(int)$boardRemaining);$elapsedForScore=max(0,(int)$question['time_limit']-$remainingForScore);
                        // Find-pairs keeps its original end-of-round award. Closed cards
                        // have already awarded their per-card shares above, so the final
                        // response row stores the aggregate only and must not award again.
                        if($answerMode==='find_pairs')$delta=live_score_for_accuracy(max(0,(int)($session['points_correct']??1000)),$accuracy,(int)$question['time_limit'],$remainingForScore,!empty($session['speed_bonus']));
                        $boardTotalPoints=$answerMode==='closed_cards'?(int)($state['points_earned']??0):$delta;
                        $insBoard=$pdo->prepare('INSERT IGNORE INTO live_session_responses(session_id,question_id,player_id,answer_id,is_correct,points,answer_text,correct_count,wrong_count,elapsed_seconds) VALUES(?,?,?,?,?,?,?,?,?,?)');
                        $insBoard->execute([$id,$question['id'],$pid,0,($answerMode==='find_pairs'||$wrongCount===0)?1:0,$boardTotalPoints,$answerSummary,$correctCount,$wrongCount,$elapsedForScore]);
                        if($insBoard->rowCount()>0){
                            $state['result_recorded']=true;
                            $state['result_points']=$boardTotalPoints;
                            if($answerMode==='find_pairs'){$awardInserted=true;$delta=$boardTotalPoints;$event['points']=$boardTotalPoints;}
                            $event['board_points']=$boardTotalPoints;
                            $event['correct_count']=$correctCount;
                            $event['wrong_count']=$wrongCount;
                            $event['elapsed_seconds']=$elapsedForScore;
                        }else{
                            // The aggregate response already exists. Reuse its saved award
                            // for the completion UI, but never add it to the player's score again.
                            $savedBoardResult=$pdo->prepare('SELECT points,correct_count,wrong_count,elapsed_seconds FROM live_session_responses WHERE session_id=? AND question_id=? AND player_id=? LIMIT 1');
                            $savedBoardResult->execute([$id,$question['id'],$pid]);
                            $savedBoardResult=$savedBoardResult->fetch()?:[];
                            $savedAggregatePoints=(int)($savedBoardResult['points']??0);
                            $state['result_recorded']=true;
                            $state['result_points']=$savedAggregatePoints;
                            $event['board_points']=$savedAggregatePoints;
                            if($answerMode==='find_pairs'){$delta=$savedAggregatePoints;$event['points']=$savedAggregatePoints;}
                            $event['correct_count']=(int)($savedBoardResult['correct_count']??$correctCount);
                            $event['wrong_count']=(int)($savedBoardResult['wrong_count']??$wrongCount);
                            $event['elapsed_seconds']=(int)($savedBoardResult['elapsed_seconds']??$elapsedForScore);
                        }
                    }
                    if(isset($event['board'])&&!empty($state['result_recorded']))$event['board']['points_awarded']=(int)($state['result_points']??0);
                    $stateJson=json_encode($state,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);$pdo->prepare('UPDATE live_session_player_states SET state_json=? WHERE session_id=? AND question_id=? AND player_id=?')->execute([$stateJson,$id,$question['id'],$pid]);
                    if($awardInserted&&$delta!==0){$pdo->prepare('UPDATE live_session_players SET score=GREATEST(0,score+?) WHERE id=? AND session_id=?')->execute([$delta,$pid,$id]);$event['points']=$delta;}
                    $pdo->commit();$scoreQ=$pdo->prepare('SELECT score FROM live_session_players WHERE id=? AND session_id=?');$scoreQ->execute([$pid,$id]);$freshScore=(int)($scoreQ->fetchColumn()?:$player['score']);
                    echo json_encode(['ok'=>true,'action'=>$gameAction,'score'=>$freshScore,'csrf'=>$liveCsrf]+$event,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit;
                }catch(Throwable $gameError){if($pdo->inTransaction())$pdo->rollBack();error_log('[QuizSpace Live board action] '.$gameError->__toString());http_response_code(500);echo json_encode(['ok'=>false,'error'=>'Не вдалося зберегти стан ігрового поля.'],JSON_UNESCAPED_UNICODE);exit;}
            }
            if($answerMode==='matching' && !empty($question['payload_json'])){
                $payload=json_decode((string)$question['payload_json'],true);if(!is_array($payload))$payload=[];
                $payload=live_ensure_matching_keys((int)$question['id'],$payload);
                $pairs=is_array($payload['pairs']??null)?$payload['pairs']:[];
                $submitted=json_decode($givenText,true);$mapping=is_array($submitted['mapping']??null)?$submitted['mapping']:[];
                if(count($pairs)<2||count($mapping)<1){http_response_code(422);echo json_encode(['ok'=>false,'error'=>'Створіть хоча б одну пару перед перевіркою.','csrf'=>$liveCsrf],JSON_UNESCAPED_UNICODE);exit;}
                $answerQ=db()->prepare('SELECT id,answer_text,image_url FROM live_quiz_answers WHERE question_id=? ORDER BY sort_order,id');$answerQ->execute([$question['id']]);$answerRows=$answerQ->fetchAll();
                $answersById=[];foreach($answerRows as $ar)$answersById[(string)$ar['id']]=$ar;
                $allowed=[];$expected=[];$givenParts=[];$correctParts=[];$used=[];$correctPairCount=0;$allCorrect=true;$firstAnswerId=0;
                // Build the complete opaque-key map before validating user choices;
                // do not accidentally reject a right-side item from a later pair.
                foreach($pairs as $pair){
                    $leftId=(string)($pair['left_id']??'');$rightKey=(string)($pair['right_id']??'');$dbAnswerId=(string)($pair['answer_id']??'');
                    if($leftId===''||$rightKey===''||$dbAnswerId===''||!isset($answersById[$dbAnswerId]))continue;
                    $allowed[$rightKey]=$answersById[$dbAnswerId];$expected[$leftId]=$rightKey;
                    if($firstAnswerId===0)$firstAnswerId=(int)$dbAnswerId;
                }
                if(count($expected)!==count($pairs)){http_response_code(422);echo json_encode(['ok'=>false,'error'=>'Не вдалося перевірити набір пар. Оновіть сторінку й спробуйте ще раз.','csrf'=>$liveCsrf],JSON_UNESCAPED_UNICODE);exit;}
                foreach($pairs as $pair){
                    $leftId=(string)$pair['left_id'];$rightKey=(string)$pair['right_id'];$chosen=(string)($mapping[$leftId]??'');
                    $leftLabel=trim((string)($pair['prompt']??''));if($leftLabel==='')$leftLabel='Зображення '.(count($correctParts)+1);
                    $correctParts[]=$leftLabel.' → '.(string)$allowed[$rightKey]['answer_text'];
                    if($chosen==='')continue;
                    if(!isset($allowed[$chosen])||isset($used[$chosen])){http_response_code(422);echo json_encode(['ok'=>false,'error'=>'Перевірте, що кожна відповідь використана лише один раз.','csrf'=>$liveCsrf],JSON_UNESCAPED_UNICODE);exit;}
                    $used[$chosen]=true;
                    $givenParts[]=$leftLabel.' → '.(string)$allowed[$chosen]['answer_text'];
                    if(hash_equals($rightKey,$chosen))$correctPairCount++;else $allCorrect=false;
                }
                $answerAccuracy=$correctPairCount/count($pairs);$correctAnswerCount=$correctPairCount;$wrongAnswerCount=count($pairs)-$correctPairCount;$answerCorrect=$allCorrect&&count($mapping)===count($pairs);$answerId=$firstAnswerId;$answerText=implode("\n",$givenParts);$correctText=implode("\n",$correctParts);
            }elseif(in_array($answerMode,['letters','words','text'],true)){
                if($givenText===''){http_response_code(422);echo json_encode(['ok'=>false,'error'=>$answerMode==='text'?'Введіть відповідь.':'Введіть зібрану відповідь.']);exit;}
                $ca=db()->prepare('SELECT id,answer_text FROM live_quiz_answers WHERE question_id=? AND is_correct=1 LIMIT 1');$ca->execute([$question['id']]);$correctRow=$ca->fetch();if(!$correctRow){http_response_code(500);echo json_encode(['ok'=>false,'error'=>'correct_answer_missing']);exit;}
                $answerId=(int)$correctRow['id'];$answerText=$givenText;$correctText=(string)$correctRow['answer_text'];
                $givenKey=$answerMode==='letters'?quiz_letters_answer_key($givenText,$correctText):quiz_text_key($givenText);
                $answerCorrect=$givenKey!=='' && hash_equals(quiz_text_key($correctText),$givenKey);$answerAccuracy=$answerCorrect?1.0:0.0;$correctAnswerCount=$answerCorrect?1:0;$wrongAnswerCount=$answerCorrect?0:1;
            }else{
                $as=db()->prepare('SELECT id,answer_text,is_correct FROM live_quiz_answers WHERE id=? AND question_id=?');$as->execute([$answerId,$question['id']]);$answer=$as->fetch();if(!$answer){http_response_code(422);echo json_encode(['ok'=>false,'error'=>'Оберіть відповідь.']);exit;}
                $answerCorrect=(int)$answer['is_correct']===1;$answerText=(string)$answer['answer_text'];$answerAccuracy=$answerCorrect?1.0:0.0;$correctAnswerCount=$answerCorrect?1:0;$wrongAnswerCount=$answerCorrect?0:1;
            }
            $oldResponse=db()->prepare('SELECT is_correct,points,answer_text,correct_count,wrong_count,elapsed_seconds FROM live_session_responses WHERE session_id=? AND question_id=? AND player_id=?');$oldResponse->execute([$id,$question['id'],$pid]);$existingResponse=$oldResponse->fetch();
            if($existingResponse){$answerCorrect=(int)$existingResponse['is_correct']===1;$awardedPoints=(int)$existingResponse['points'];}
            else{
                $remaining=(int)db()->query("SELECT GREATEST(0, {$question['time_limit']} - FLOOR(TIMESTAMPDIFF(MICROSECOND, '{$session['question_started_at']}', CURRENT_TIMESTAMP(6))/1000000))")->fetchColumn();
                if($remaining<=0){http_response_code(409);echo json_encode(['ok'=>false,'expired'=>true,'error'=>'Час на відповідь завершився. Очікуйте наступного питання.','points'=>0,'score'=>(int)$player['score']],JSON_UNESCAPED_UNICODE);exit;}
                $base=max(0,(int)($session['points_correct']??1000));$awardedPoints=live_score_for_accuracy($base,$answerAccuracy,(int)$question['time_limit'],$remaining,!empty($session['speed_bonus']));$newScore=max(0,(int)$player['score']+$awardedPoints);$awardedPoints=$newScore-(int)$player['score'];
                $pdo=db();$pdo->beginTransaction();
                try{
                    $elapsed=max(0,(int)$question['time_limit']-$remaining);
                    $ins=$pdo->prepare('INSERT IGNORE INTO live_session_responses(session_id,question_id,player_id,answer_id,is_correct,points,answer_text,correct_count,wrong_count,elapsed_seconds) VALUES(?,?,?,?,?,?,?,?,?,?)');
                    $ins->execute([$id,$question['id'],$pid,$answerId,$answerCorrect?1:0,$awardedPoints,$answerText,$correctAnswerCount,$wrongAnswerCount,$elapsed]);
                    if($ins->rowCount()>0){$pdo->prepare('UPDATE live_session_players SET score=GREATEST(0,score+?) WHERE id=? AND session_id=?')->execute([$awardedPoints,$pid,$id]);$pdo->commit();}
                    else{$pdo->rollBack();$oldResponse->execute([$id,$question['id'],$pid]);$existingResponse=$oldResponse->fetch();$answerCorrect=(int)($existingResponse['is_correct']??0)===1;$awardedPoints=(int)($existingResponse['points']??0);}
                }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
            }
            $scoreQ=db()->prepare('SELECT score,team_id FROM live_session_players WHERE id=? AND session_id=?');$scoreQ->execute([$pid,$id]);$freshPlayer=$scoreQ->fetch();$newScore=(int)($freshPlayer['score']??$player['score']);
            $rankQ=db()->prepare('SELECT id,nickname,avatar,score,team_id FROM live_session_players WHERE session_id=? ORDER BY score DESC,joined_at');$rankQ->execute([$id]);$answerRanking=$rankQ->fetchAll();$answerRank=1;foreach($answerRanking as $ri=>$rr){if((int)$rr['id']===$pid){$answerRank=$ri+1;break;}}
            $publicAnswerRanking=array_map(static function(array $row):array{unset($row['id']);return $row;},array_slice($answerRanking,0,5));
            $teamRows=[];
            if(($session['team_mode']??'individual')==='teams'){$teamQ=db()->prepare('SELECT t.id,t.name,t.color,COUNT(p.id) member_count,COALESCE(SUM(p.score),0) score,(SELECT COUNT(*) FROM live_session_responses r JOIN live_session_players px ON px.id=r.player_id WHERE r.session_id=t.session_id AND px.team_id=t.id) response_count FROM live_session_teams t LEFT JOIN live_session_players p ON p.team_id=t.id AND p.session_id=t.session_id WHERE t.session_id=? GROUP BY t.id,t.name,t.color,t.sort_order ORDER BY score DESC,t.sort_order');$teamQ->execute([$id]);$teamRows=$teamQ->fetchAll();}
            echo json_encode(['ok'=>true,'points'=>(int)$awardedPoints,'correct'=>$answerCorrect,'correct_count'=>$correctAnswerCount,'wrong_count'=>$wrongAnswerCount,'score'=>$newScore,'rank'=>$answerRank,'ranking'=>$publicAnswerRanking,'team_id'=>(int)($freshPlayer['team_id']??0),'teams'=>$teamRows,'csrf'=>$liveCsrf],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit;
        }
        $totalQ=db()->prepare('SELECT COUNT(*) FROM live_quiz_questions WHERE quiz_id=?');$totalQ->execute([(int)$session['quiz_id']]);$totalQuestions=(int)$totalQ->fetchColumn();
        $current=(int)$session['current_question'];$question=null;$answered=false;$remaining=0;
        $phase=($session['status']==='running'&&$session['intermission_until']!==null)?'intermission':$session['status'];$intermissionRemaining=0;
        if($phase==='intermission')$intermissionRemaining=max(0,(int)db()->query("SELECT CEIL(GREATEST(0,TIMESTAMPDIFF(MICROSECOND,CURRENT_TIMESTAMP(6),'{$session['intermission_until']}'))/1000000)")->fetchColumn());
        if($session['status']==='running'&&$current>=0&&$current<$totalQuestions){
            $questionQ=db()->prepare('SELECT * FROM live_quiz_questions WHERE quiz_id=? ORDER BY sort_order,id LIMIT 1 OFFSET ?');$questionQ->execute([(int)$session['quiz_id'],$current]);$question=$questionQ->fetch();
            if($question){
                $question['number']=$current+1;
                $question['image_url']=!empty($question['image_url'])?asset_url((string)$question['image_url']):null;
                $mode=(string)($question['answer_mode']??'choice');
                $readPayload=json_decode((string)($question['payload_json']??''),true);
                if(is_array($readPayload)){
                    if(is_array($readPayload['cards']??null))$mode='closed_cards';
                    elseif(is_array($readPayload['slots']??null))$mode='find_pairs';
                    elseif(is_array($readPayload['pairs']??null)&&$mode==='choice')$mode='matching';
                }
                if($mode!==(string)($question['answer_mode']??'choice')){
                    db()->prepare('UPDATE live_quiz_questions SET answer_mode=? WHERE id=? AND quiz_id=?')->execute([$mode,(int)$question['id'],(int)$session['quiz_id']]);
                    $question['answer_mode']=$mode;
                }
                if($mode==='find_pairs' && !empty($question['payload_json'])){
                    $payload=json_decode((string)$question['payload_json'],true);$slots=is_array($payload['slots']??null)?$payload['slots']:[];$state=live_load_player_state((int)$id,(int)$question['id'],$pid);
                    $openSlots=array_values(array_map('strval',(array)($state['open_slots']??[])));$matchedKeys=array_values(array_map('strval',(array)($state['matched_pair_keys']??[])));
                    if(count($openSlots)===2&&isset($state['mismatch_until'])&&(int)$state['mismatch_until']<=time()){$openSlots=[];$state['open_slots']=[];unset($state['mismatch_until']);db()->prepare('UPDATE live_session_player_states SET state_json=? WHERE session_id=? AND question_id=? AND player_id=?')->execute([json_encode($state,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),$id,$question['id'],$pid]);}
                    $matchedSlots=[];$question['find_pairs_cards']=[];
                    foreach($slots as $slot){$slotId=(string)($slot['id']??'');$isMatched=in_array((string)($slot['pair_key']??''),$matchedKeys,true);$isOpen=$isMatched||in_array($slotId,$openSlots,true);if($isMatched)$matchedSlots[]=$slotId;$image=$isOpen?trim((string)($slot['image']??'')):'';$question['find_pairs_cards'][]=['id'=>$slotId,'open'=>$isOpen,'matched'=>$isMatched,'text'=>$isOpen?(string)($slot['text']??''):'','image_url'=>$image!==''?asset_url($image):null];}
                    $question['board_mode']='find_pairs';$question['board_state']=['moves'=>(int)($state['moves']??0),'found'=>count($matchedKeys),'total'=>(int)($payload['pair_count']??0),'complete'=>!empty($state['complete']),'points_awarded'=>(int)($state['result_points']??0)];unset($question['payload_json'],$question['letter_tiles_json']);
                }elseif($mode==='closed_cards' && !empty($question['payload_json'])){
                    $payload=json_decode((string)($question['payload_json']??''),true);
                    if(!is_array($payload))$payload=[];
                    $cards=live_order_closed_cards(live_normalize_closed_cards(is_array($payload['cards']??null)?$payload['cards']:[]),(int)$id,!empty($payload['shuffle_cards']));
                    $state=live_load_player_state((int)$id,(int)$question['id'],$pid);
                    $opened=live_normalize_card_id_list($state['opened_cards']??[]);
                    $viewed=live_normalize_card_id_list($state['viewed_cards']??($state['opened_cards']??[]));
                    $answeredCards=is_array($state['answered_cards']??null)?$state['answered_cards']:[];
                    foreach($opened as $openedId){if(!in_array($openedId,$viewed,true))$viewed[]=$openedId;}
                    foreach($answeredCards as $answeredId=>$savedAnswer){if(is_array($savedAnswer)&&!in_array((string)$answeredId,$viewed,true))$viewed[]=(string)$answeredId;}
                    $validIds=[];$questionCount=0;$viewedCount=0;$answeredCount=0;$question['closed_cards']=[];
                    foreach($cards as $card){
                        $cardId=(string)$card['id'];
                        $validIds[]=$cardId;
                        $type=in_array($card['content_type'],['question','task'],true)?$card['content_type']:'info';
                        $isQuestion=in_array($type,['question','task'],true);
                        $isOpen=in_array($cardId,$opened,true);
                        $wasViewed=in_array($cardId,$viewed,true);
                        $answerState=$answeredCards[$cardId]??$answeredCards[(int)$cardId]??null;
                        if($isQuestion){$questionCount++;if(is_array($answerState))$answeredCount++;}
                        if($wasViewed)$viewedCount++;
                        $out=[
                            'id'=>$cardId,
                            'card_number'=>(int)$card['card_number'],
                            // Do not reveal the actual content kind before this player opens the card.
                            'content_type'=>$isOpen?$type:'closed',
                            'question_text'=>'',
                            'opened'=>$isOpen,
                            'viewed'=>$wasViewed,
                            'answered'=>is_array($answerState),
                        ];
                        if($isOpen){
                            $out['question_text']=(string)$card['question_text'];
                            $out['text_content']=(string)$card['text_content'];
                            $out['image_url']=$card['image_path']!==''?asset_url($card['image_path']):null;
                            $out['audio_url']=$card['audio_url']!==''?asset_url($card['audio_url']):null;
                            if($type==='question')$out['options']=$card['options'];
                            if($type==='task'){$out['task_type']=$card['task_type'];$out['task_payload']=$card['task_payload'];}
                        }
                        if(is_array($answerState)){
                            $out['is_correct']=(bool)($answerState['is_correct']??false);
                            $out['selected_index']=(int)($answerState['answer_index']??-1);
                            $out['correct_answer']=(string)($answerState['correct_answer']??'');
                            $out['answer_text']=(string)($answerState['answer_text']??'');
                            $out['points']=(int)($answerState['points']??0);
                        }
                        $question['closed_cards'][]=$out;
                    }
                    // Discard stale IDs from old decks so an obsolete card cannot block completion.
                    $viewedCount=0;foreach($validIds as $validId)if(in_array($validId,$viewed,true))$viewedCount++;
                    $question['board_mode']='closed_cards';
                    $question['board_state']=[
                        'opened_count'=>$viewedCount,
                        'answered_count'=>$answeredCount,
                        'question_count'=>$questionCount,
                        'total'=>count($validIds),
                        'complete'=>count($validIds)>0&&$viewedCount===count($validIds)&&$answeredCount===$questionCount,
                        'points_awarded'=>(int)($state['result_points']??0),
                    ];
                    unset($question['payload_json'],$question['letter_tiles_json']);
                }elseif($mode==='matching' && !empty($question['payload_json'])){
                    $payload=json_decode((string)$question['payload_json'],true);if(!is_array($payload))$payload=[];
                    $payload=live_ensure_matching_keys((int)$question['id'],$payload);$pairs=is_array($payload['pairs']??null)?$payload['pairs']:[];
                    $aa=db()->prepare('SELECT id,answer_text,image_url FROM live_quiz_answers WHERE question_id=?');$aa->execute([$question['id']]);$answerRows=$aa->fetchAll();$answersById=[];foreach($answerRows as $ar)$answersById[(string)$ar['id']]=$ar;
                    $question['matching_left']=[];$question['matching_right']=[];
                    foreach($pairs as $pair){
                        $image=trim((string)($pair['prompt_image']??''));
                        $question['matching_left'][]=['id'=>(string)($pair['left_id']??''),'prompt'=>(string)($pair['prompt']??''),'image_url'=>$image!==''?asset_url($image):null];
                        $dbAnswerId=(string)($pair['answer_id']??'');$ar=$answersById[$dbAnswerId]??null;if(!$ar)continue;
                        $answerImage=trim((string)($pair['answer_image']??''));
                        $question['matching_right'][]=['id'=>(string)($pair['right_id']??''),'answer_text'=>(string)$ar['answer_text'],'image_url'=>$answerImage!==''?asset_url($answerImage):(!empty($ar['image_url'])?asset_url((string)$ar['image_url']):null)];
                    }
                    usort($question['matching_right'],static fn($left,$right)=>strcmp(sha1((string)$left['id']),sha1((string)$right['id'])));
                    $matchingState=live_load_player_state((int)$id,(int)$question['id'],$pid);
                    $question['matching_state']=['mapping'=>is_array($matchingState['mapping']??null)?$matchingState['mapping']:[]];
                    $question['board_mode']='matching';
                    unset($question['payload_json'],$question['letter_tiles_json']);
                }elseif(in_array($mode,['letters','words'],true)){
                    $question['letter_tiles']=json_decode((string)($question['letter_tiles_json']??'[]'),true)?:[];
                    if(!$question['letter_tiles']){
                        // Older saved Live questions may predate letter_tiles_json.
                        // Rebuild the movable blocks from the verified correct answer instead
                        // of rendering an empty board that can never be submitted.
                        $correctTilesQ=db()->prepare('SELECT answer_text FROM live_quiz_answers WHERE question_id=? AND is_correct=1 ORDER BY id LIMIT 1');
                        $correctTilesQ->execute([$question['id']]);
                        $savedCorrect=(string)($correctTilesQ->fetchColumn()?:'');
                        if($savedCorrect!==''){
                            $question['letter_tiles']=$mode==='letters'
                                ? (preg_split('//u',$savedCorrect,-1,PREG_SPLIT_NO_EMPTY)?:[])
                                : (preg_split('/\s+/u',trim($savedCorrect),-1,PREG_SPLIT_NO_EMPTY)?:[]);
                            if(count($question['letter_tiles'])>1)shuffle($question['letter_tiles']);
                        }
                    }
                    unset($question['letter_tiles_json']);
                } else{$aa=db()->prepare('SELECT id,answer_text,image_url FROM live_quiz_answers WHERE question_id=? ORDER BY sort_order,id');$aa->execute([$question['id']]);$question['answers']=$aa->fetchAll();}
                if($session['question_started_at']!==null){
                    $remaining=(int)db()->query("SELECT GREATEST(0, {$question['time_limit']} - FLOOR(TIMESTAMPDIFF(MICROSECOND, '{$session['question_started_at']}', CURRENT_TIMESTAMP(6))/1000000))")->fetchColumn();
                    $rr=db()->prepare('SELECT is_correct,points,answer_text,correct_count,wrong_count,elapsed_seconds FROM live_session_responses WHERE session_id=? AND question_id=? AND player_id=? LIMIT 1');
                    $rr->execute([$id,$question['id'],$pid]);$playerResponse=$rr->fetch()?:null;
                    // Board games finish through their own progress state. Do not treat the
                    // final board aggregate as a normal single-answer event; doing so
                    // displayed a second generic “Правильно!” screen after the board result.
                    $answered=(bool)$playerResponse && !in_array($mode,['find_pairs','closed_cards'],true);
                }
            }
        }
        $roundPoints=0;if($phase==='intermission'&&$question){$round=db()->prepare('SELECT points FROM live_session_responses WHERE session_id=? AND question_id=? AND player_id=?');$round->execute([$id,$question['id'],$pid]);$roundPoints=(int)($round->fetchColumn()?:0);}
        // No leaderboard is needed in the lobby or while a question is being answered.
        $needsLeaderboard=($phase==='intermission'||$session['status']==='finished');$ranking=[];$rank=1;
        if($needsLeaderboard){$rankQ=db()->prepare('SELECT id,nickname,avatar,score,team_id FROM live_session_players WHERE session_id=? ORDER BY score DESC,joined_at');$rankQ->execute([$id]);$ranking=$rankQ->fetchAll();foreach($ranking as $i=>$row){if((int)$row['id']===$pid){$rank=$i+1;break;}}}
        $publicRanking=array_map(static function(array $row) use($pid):array{$row['is_me']=(int)$row['id']===$pid;unset($row['id']);return $row;},$ranking);
        $teamRows=[];
        if($needsLeaderboard&&($session['team_mode']??'individual')==='teams'){$teamQ=db()->prepare('SELECT t.id,t.name,t.color,COUNT(p.id) member_count,COALESCE(SUM(p.score),0) score FROM live_session_teams t LEFT JOIN live_session_players p ON p.team_id=t.id AND p.session_id=t.session_id WHERE t.session_id=? GROUP BY t.id,t.name,t.color,t.sort_order ORDER BY score DESC,t.sort_order');$teamQ->execute([$id]);$teamRows=$teamQ->fetchAll();}
        $myTeam=null;if(!empty($player['team_id'])){$mt=db()->prepare('SELECT id,name,color FROM live_session_teams WHERE id=? AND session_id=?');$mt->execute([(int)$player['team_id'],$id]);$myTeam=$mt->fetch()?:null;}
        $relayMode=(($session['team_mode']??'individual')==='teams'&&($session['team_play_mode']??'parallel')==='relay');$canAnswer=true;$activeNickname=null;
        $joinedMidGame=$player['join_after_question']!==null;
        if($question){$liveGameMode=(string)($question['board_mode']??$question['answer_mode']??'live');$question['interaction_settings']=qs_parse_interaction_settings($session['interaction_settings_json']??null,$liveGameMode==='words'?'sentence':($liveGameMode==='closed_cards'?'memory':($liveGameMode==='find_pairs'?'pairs':$liveGameMode)));}
        $currentIsInteractiveBoard=$question&&in_array((string)($question['board_mode']??''),['closed_cards','find_pairs','matching'],true);
        // Keep the late-join restriction for ordinary questions, but never hide
        // the whole board from a participant who joined during a board round.
        if($joinedMidGame && $session['status']==='running' && $current <= (int)$player['join_after_question'] && !$currentIsInteractiveBoard){$canAnswer=false;$activeNickname='Наступне питання';}
        elseif($relayMode&&$session['status']==='running'&&$question&&$myTeam&&!$currentIsInteractiveBoard){$turnQ=db()->prepare('SELECT id,nickname FROM live_session_players WHERE session_id=? AND team_id=? ORDER BY joined_at,id');$turnQ->execute([$id,(int)$myTeam['id']]);$teamMembers=$turnQ->fetchAll();$teamSize=count($teamMembers);$activeTurn=$teamSize?($current%$teamSize):0;$activeMember=$teamMembers[$activeTurn]??null;$canAnswer=$activeMember&&(int)$activeMember['id']===$pid;$activeNickname=(string)($activeMember['nickname']??'');}
        $roundBoardMode=(string)($question['board_mode']??$question['answer_mode']??'');
        echo json_encode(['csrf'=>$liveCsrf,'status'=>$session['status'],'phase'=>$phase,'score'=>(int)$player['score'],'rank'=>$rank,'ranking'=>array_slice($publicRanking,0,5),'total'=>$totalQuestions,'question'=>$question,'current_question_id'=>(int)($question['id']??0),'remaining'=>$remaining,'intermission_remaining'=>$intermissionRemaining,'round_points'=>$roundPoints,'round_board_mode'=>$roundBoardMode,'answered'=>$answered,'my_response'=>$playerResponse??null,'players'=>$publicRanking,'team_mode'=>$session['team_mode']??'individual','team_play_mode'=>$session['team_play_mode']??'parallel','can_answer'=>$canAnswer,'joined_mid_game'=>$joinedMidGame,'join_after_question'=>$player['join_after_question'],'active_nickname'=>$activeNickname,'my_team'=>$myTeam,'teams'=>$teamRows],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit;
    }

    /* Import any supported existing QuizSpace exercise into a Live snapshot. Source materials stay untouched. */
    if($action==='live-from-quiz' && $id && $_SERVER['REQUEST_METHOD']==='POST'){
        require_role('teacher','admin'); ensure_quiz_answer_image_column();
        $source = null;
        try {
            check_csrf();
            // Resolve the source course first so migration failures can be shown
            // on that course page instead of falling through to a generic HTTP 500.
            $q=db()->prepare('SELECT id,course_id,title,quiz_type FROM quizzes WHERE id=?');
            $q->execute([$id]);
            $source=$q->fetch();
            if(!$source||!can_manage_course((int)$source['course_id'],$u)){
                http_response_code(404);
                exit('Квиз не найден или нет доступа.');
            }
            ensure_live_tables();
            $type=(string)($source['quiz_type']??'normal');
            if (in_array(str_replace(['_','-','/',' '], '', strtolower(trim($type))), ['truefalse','tf'], true)) $type='true_false';
            $isTrueFalse = ($type === 'true_false');
            $rows=[];
            $mode='choice';
            if(in_array($type,['normal','true_false'],true)){
                // Older imported databases do not always have sort_order or image_path
                // on questions. Resolve available fields before constructing the query;
                // True/False Live import only requires the prompt and correct answer.
                $questionColumns=array_column(db()->query('SHOW COLUMNS FROM questions')->fetchAll(),'Field');
                if(!in_array('question_text',$questionColumns,true)) throw new RuntimeException('У таблиці questions відсутнє поле question_text.');
                $questionOrder=in_array('sort_order',$questionColumns,true)?'sort_order,id':'id';
                $questionImage=in_array('image_path',$questionColumns,true)?'image_path':'NULL AS image_path';
                $qRows=db()->prepare('SELECT id,question_text,'.$questionImage.' FROM questions WHERE quiz_id=? ORDER BY '.$questionOrder);
                $qRows->execute([$id]);
                foreach($qRows->fetchAll() as $qr){
                    // QuizSpace True/False answers are stored in insertion order by id.
                    // The source quiz_answers table does not have a sort_order column.
                    $a=db()->prepare('SELECT answer_text,is_correct,image_path FROM quiz_answers WHERE question_id=? ORDER BY id');
                    $a->execute([$qr['id']]);
                    $opts=$a->fetchAll();
                    $correct='';
                    $options=[];$answerImages=[];
                    foreach($opts as $o){
                        $optionText=(string)$o['answer_text'];$options[]=$optionText;
                        if(trim((string)($o['image_path']??''))!=='')$answerImages[$optionText]=(string)$o['image_path'];
                        if((int)$o['is_correct']===1)$correct=$optionText;
                    }
                    if($isTrueFalse && $correct!==''){
                        // The builder stores True/False rows by ID; normalize older translations
                        // but always provide exactly two choices in the Live snapshot.
                        $normalized=mb_strtolower(trim($correct));
                        $correct=in_array($normalized,['false','no','ні','нет','неверно','неправда','неправильно','хибно','невірно','ложь','0'],true)?'False':'True';
                        $options=['True','False'];
                    }
                    if($correct!=='')$rows[]=['prompt'=>$qr['question_text'],'correct'=>$correct,'options'=>$options,'answer_images'=>$answerImages,'image'=>$qr['image_path']??''];
                }
            }elseif($type==='qa'){
                // The standard Q&A exercise is a multiple-choice quiz, not a free-text
                // response. Build its Live snapshot using the same distractor pool and
                // configured option/question limits as the ordinary Q&A play route.
                ensure_qa_question_limit_column();
                $mode='choice';
                $qRows=db()->prepare("SELECT id,question_text,correct_answer,image_path FROM bank_questions WHERE quiz_id=? AND TRIM(COALESCE(question_text,''))<>'' AND TRIM(COALESCE(correct_answer,''))<>'' ORDER BY id");
                $qRows->execute([$id]);
                // Keep one entry per bank_questions.id. Repeated prompt text is valid content.
                $qaPool=[];
                foreach($qRows->fetchAll() as $qaRow){if(quiz_text_key((string)$qaRow['question_text'])==='')continue;$qaPool[]=$qaRow;}
                $qaAnswerPool=[];$seenQaAnswers=[];
                foreach($qaPool as $qaRow){$answerText=trim((string)$qaRow['correct_answer']);$answerKey=quiz_text_key($answerText);if($answerKey!==''&&!isset($seenQaAnswers[$answerKey])){$seenQaAnswers[$answerKey]=true;$qaAnswerPool[]=$answerText;}}
                $qaSettingsQ=db()->prepare('SELECT qa_option_count,qa_question_limit FROM quizzes WHERE id=?');$qaSettingsQ->execute([$id]);$qaSettings=$qaSettingsQ->fetch()?:[];
                $wantedOptions=max(2,min(4,(int)($qaSettings['qa_option_count']??4)));
                $questionLimit=max(0,min(100,(int)($qaSettings['qa_question_limit']??0)));
                if($questionLimit>0&&count($qaPool)>$questionLimit){shuffle($qaPool);$qaPool=array_slice($qaPool,0,$questionLimit);}
                foreach($qaPool as $qaRow){
                    $correctAnswer=trim((string)$qaRow['correct_answer']);$correctKey=quiz_text_key($correctAnswer);
                    $wrongAnswers=array_values(array_filter($qaAnswerPool,static fn($candidate)=>quiz_text_key((string)$candidate)!==$correctKey));shuffle($wrongAnswers);
                    $choiceOptions=array_merge([$correctAnswer],array_slice($wrongAnswers,0,$wantedOptions-1));
                    $choiceOptions=array_values(array_unique($choiceOptions));shuffle($choiceOptions);
                    if(count($choiceOptions)<2)continue;
                    $rows[]=['prompt'=>$qaRow['question_text'],'correct'=>$correctAnswer,'options'=>$choiceOptions,'exact_options'=>true,'image'=>$qaRow['image_path']??''];
                }
                if(!$rows)throw new RuntimeException('У квізі «Питання → Відповідь» немає достатньо різних правильних відповідей для створення варіантів Live. Додайте щонайменше два різні питання з різними відповідями.');
            }elseif($type==='fill'){
                $qRows=db()->prepare('SELECT id,sentence_template,correct_answer,answer_mode FROM fill_blank_items WHERE quiz_id=? ORDER BY sort_order,id');
                $qRows->execute([$id]);
                foreach($qRows->fetchAll() as $r){
                    $a=db()->prepare('SELECT option_text FROM fill_blank_options WHERE item_id=? ORDER BY sort_order,id');
                    $a->execute([$r['id']]);
                    $fillOptions=array_column($a->fetchAll(),'option_text');
                    $savedMode=(string)($r['answer_mode']??'choice');
                    $rowMode=($savedMode==='type'||count($fillOptions)<2)?'text':($savedMode==='drag'?'matching':'choice');
                    $rows[]=['prompt'=>$r['sentence_template'],'correct'=>$r['correct_answer'],'options'=>$fillOptions,'mode'=>$rowMode];
                }
            }elseif($type==='sentence'){
                $mode='words';
                $qRows=db()->prepare('SELECT prompt,correct_sentence FROM sentence_builder_items WHERE quiz_id=? ORDER BY sort_order,id');
                $qRows->execute([$id]);
                foreach($qRows->fetchAll() as $r)$rows[]=['prompt'=>$r['prompt']?:'Складіть правильне речення','correct'=>$r['correct_sentence']];
            }elseif($type==='letters'){
                ensure_letter_builder_schema();
                $mode='letters';
                $qRows=db()->prepare('SELECT prompt,correct_answer,image_path FROM letter_builder_items WHERE quiz_id=? ORDER BY sort_order,id');
                $qRows->execute([$id]);
                foreach($qRows->fetchAll() as $r)$rows[]=['prompt'=>$r['prompt']?:'Складіть слово','correct'=>$r['correct_answer'],'image'=>$r['image_path']??''];
            }elseif($type==='flashcards'){
                $mode='text';
                ensure_flashcard_audio_schema();
                $qRows=db()->prepare('SELECT front_text,back_text,front_image_path FROM flashcards WHERE quiz_id=? ORDER BY id');
                $qRows->execute([$id]);
                foreach($qRows->fetchAll() as $r)$rows[]=['prompt'=>$r['front_text'],'correct'=>$r['back_text'],'image'=>$r['front_image_path']??''];
            }else{
                flash('Цей формат поки не підтримується Live-імпортом.');
                redirect('course/'.(int)$source['course_id']);
            }
            $pool=[];
            $poolImageMap=[];foreach($rows as $r){if(trim((string)($r['correct']??''))!=='')$pool[]=(string)$r['correct'];foreach((array)($r['answer_images']??[]) as $label=>$imagePath)$poolImageMap[(string)$label]=(string)$imagePath;}
            $items=[];
            foreach($rows as $r){
                $correct=trim((string)($r['correct']??''));
                if($correct==='')continue;
                $options=(array)($r['options']??[]);
                $rowMode=(string)($r['mode']??$mode);
                if($isTrueFalse && in_array(mb_strtolower(trim($correct)),['true','false'],true)){
                    $options=['True','False'];
                } elseif(in_array($rowMode,['choice','matching'],true)){
                    if(!empty($r['exact_options'])){
                        $options[]=$correct;
                    }else{
                        $options[]=$correct;
                        foreach($pool as $candidate){
                            if(mb_strtolower(trim($candidate))!==mb_strtolower($correct))$options[]=$candidate;
                            if(count(array_unique(array_map('mb_strtolower',$options)))>=4)break;
                        }
                    }
                    $uniq=[];
                    foreach($options as $option){
                        $option=trim((string)$option);
                        if($option!==''&&!in_array(mb_strtolower($option),array_map('mb_strtolower',$uniq),true))$uniq[]=$option;
                    }
                    if(count($uniq)<2)continue;
                    $options=$uniq;
                }
                $items[]=['prompt'=>trim((string)($r['prompt']??''))?:'Оберіть правильну відповідь','correct'=>$correct,'options'=>$options,'answer_images'=>$poolImageMap,'image'=>$r['image']??'','mode'=>$rowMode];
            }
            $liveId=live_create_from_source((int)$source['course_id'],(int)$u['id'],$source['title'].' · Live',$type,$id,$items);
            flash('Live-квіз створено на основі збереженого матеріалу.');
            redirect('live-quiz/'.$liveId);
        }catch(Throwable $e){
            error_log('[QuizSpace Live import quiz '.$id.'] '.$e->__toString());
            if(is_array($source)&&!empty($source['course_id'])){
                flash('Не вдалося створити Live-квіз: '.$e->getMessage());
                redirect('course/'.(int)$source['course_id']);
            }
            throw $e;
        }
    }

    if($action==='live-from-matching' && $id && $_SERVER['REQUEST_METHOD']==='POST'){
        require_role('teacher','admin');ensure_live_tables();check_csrf();
        $q=db()->prepare('SELECT * FROM matching_sets WHERE id=?');$q->execute([$id]);$source=$q->fetch();
        if(!$source||!can_manage_course((int)$source['course_id'],$u)){http_response_code(404);exit('Вправа не знайдена або немає доступу.');}
        $q=db()->prepare('SELECT prompt,answer,prompt_image_path,answer_image_path FROM matching_pairs WHERE set_id=? ORDER BY id');$q->execute([$id]);$rows=$q->fetchAll();
        $pairs=[];
        foreach($rows as $r){
            $prompt=trim((string)($r['prompt']??''));$answer=trim((string)($r['answer']??''));
            $promptImage=trim((string)($r['prompt_image_path']??''));$answerImage=trim((string)($r['answer_image_path']??''));
            if(($prompt!==''||$promptImage!=='')&&($answer!==''||$answerImage!==''))$pairs[]=['prompt'=>$prompt,'answer'=>$answer,'prompt_image'=>$promptImage,'answer_image'=>$answerImage];
        }
        if(count($pairs)<2){flash('Для Live-сопоставлення потрібно щонайменше дві повні пари.');redirect('course/'.(int)$source['course_id']);}
        $items=[['prompt'=>$source['title']?:'Зіставте всі пари','correct'=>'__matching_set__','mode'=>'matching','time'=>max(30,min(120,count($pairs)*20)),'payload'=>['pairs'=>$pairs]]];
        try{$liveId=live_create_from_source((int)$source['course_id'],(int)$u['id'],$source['title'].' · Live','matching',$id,$items);flash('Live-змагання створено: усі пари потрібно зіставити в одному раунді.');redirect('live-quiz/'.$liveId);}catch(Throwable $e){flash('Не вдалося створити Live-квіз: '.$e->getMessage());redirect('course/'.(int)$source['course_id']);}
    }

    if($action==='live-from-memory' && $id && $_SERVER['REQUEST_METHOD']==='POST'){
        require_role('teacher','admin');ensure_live_tables();ensure_memory_card_content_columns();ensure_memory_game_mode_column();check_csrf();
        $q=db()->prepare('SELECT * FROM memory_sets WHERE id=?');$q->execute([$id]);$source=$q->fetch();
        if(!$source||!can_manage_course((int)$source['course_id'],$u)){http_response_code(404);exit('Набір не знайдено або немає доступу.');}
        $q=db()->prepare('SELECT id,card_number,question_text,text_content,image_path,audio_url,COALESCE(content_type,\'info\') content_type,options_json,correct_option_index,task_type,task_json FROM memory_cards WHERE set_id=? ORDER BY card_number');$q->execute([$id]);$rows=$q->fetchAll();
        try{
            if(($source['game_mode']??'flip')==='pairs'){
                if(count($rows)<2)throw new RuntimeException('Для Live-режиму «Знайди пари» потрібно щонайменше дві картки.');
                $slots=[];
                foreach($rows as $card){
                    $face=['text'=>(string)($card['text_content']??''),'image'=>(string)($card['image_path']??'')];
                    for($copy=0;$copy<2;$copy++)$slots[]=['id'=>bin2hex(random_bytes(8)),'pair_key'=>(string)$card['id'],'text'=>$face['text'],'image'=>$face['image']];
                }
                shuffle($slots);
                $items=[['prompt'=>$source['title']?:'Знайдіть однакові пари','correct'=>'__find_pairs_board__','mode'=>'find_pairs','time'=>!empty($source['time_limit_seconds'])?max(30,min(600,(int)$source['time_limit_seconds'])):max(90,min(600,count($rows)*18)),'payload'=>['slots'=>$slots,'pair_count'=>count($rows)]]];
            }else{
                if(count($rows)<1)throw new RuntimeException('У наборі немає карток.');
                $cards=[];
                foreach($rows as $card){
                    $rawType=(string)($card['content_type']??'info');$type=$rawType==='question'?'question':($rawType==='task'?'task':'info');
                    $options=json_decode((string)($card['options_json']??'[]'),true);if(!is_array($options))$options=[];
                    $cleanOptions=[];foreach($options as $option){$option=trim((string)$option);if($option!=='')$cleanOptions[]=$option;}
                    if($type==='question'&&(trim((string)($card['question_text']??''))===''||count($cleanOptions)<2||!isset($cleanOptions[(int)($card['correct_option_index']??-1)])))throw new RuntimeException('У картці #'.(int)$card['card_number'].' некоректно задані питання або варіанти відповіді. Виправте картку й повторіть імпорт.');
                    $entry=['id'=>(string)$card['id'],'card_number'=>(int)$card['card_number'],'content_type'=>$type,'question_text'=>(string)($card['question_text']??''),'text_content'=>(string)($card['text_content']??''),'image_path'=>(string)($card['image_path']??''),'audio_url'=>(string)($card['audio_url']??''),'options'=>$cleanOptions,'correct_option_index'=>$type==='question'?(int)$card['correct_option_index']:-1];
                    if($type==='task'){
                        $rawTask=json_decode((string)($card['task_json']??'{}'),true);if(!is_array($rawTask))$rawTask=[];
                        $taskType=(string)($card['task_type']??'');
                        $entry['task_type']=$taskType;$entry['task_payload']=$rawTask;
                        $normalized=live_normalize_closed_cards([$entry]);$entry=$normalized[0]??$entry;
                        if(!in_array($taskType,['fill','sentence','letters'],true))throw new RuntimeException('У картці #'.(int)$card['card_number'].' вказано невідомий тип завдання.');
                        if(trim((string)$entry['question_text'])==='')throw new RuntimeException('У картці #'.(int)$card['card_number'].' не вказана інструкція до завдання.');
                        if($taskType==='fill'&&(!preg_match('/_{3,}|\{\{blank\}\}/iu',(string)($entry['task_payload']['sentence_template']??''))||trim((string)($entry['task_payload']['correct_answer']??''))===''))throw new RuntimeException('Перевірте речення з пропуском та правильну відповідь у картці #'.(int)$card['card_number'].'.');
                        if($taskType==='sentence'&&count((array)($entry['task_payload']['tokens']??[]))<2)throw new RuntimeException('У картці #'.(int)$card['card_number'].' має бути щонайменше два слова.');
                        if($taskType==='letters'&&count((array)($entry['task_payload']['letters']??[]))<2)throw new RuntimeException('У картці #'.(int)$card['card_number'].' має бути щонайменше дві літери.');
                    }
                    $cards[]=$entry;
                }
                $items=[['prompt'=>$source['title']?:'Відкрийте картки','correct'=>'__closed_cards_board__','mode'=>'closed_cards','time'=>!empty($source['time_limit_seconds'])?max(30,min(600,(int)$source['time_limit_seconds'])):max(120,min(600,count($cards)*35)),'payload'=>['cards'=>$cards,'shuffle_cards'=>!empty($source['shuffle_cards'])]]];
            }
            $liveId=live_create_from_source((int)$source['course_id'],(int)$u['id'],$source['title'].' · Live',($source['game_mode']??'flip')==='pairs'?'pairs':'memory',$id,$items);
            flash(($source['game_mode']??'flip')==='pairs'?'Live-гра «Знайди пари» створена.':'Live-гра із закритими картками створена.');redirect('live-quiz/'.$liveId);
        }catch(Throwable $e){flash('Не вдалося створити Live-гру: '.$e->getMessage());redirect('course/'.(int)$source['course_id']);}
    }

    if($action==='live-create' && $id){
        require_role('teacher','admin'); ensure_live_tables(); $courseId=$id;
        if(!can_manage_course($courseId,$u))exit('Forbidden');
        $submittedQuestions=null; $submittedTitle=null;
        if($_SERVER['REQUEST_METHOD']==='POST'){
            check_csrf();
            $title=trim((string)($_POST['title']??'')); $prompts=$_POST['prompt']??[]; $images=$_POST['image_url']??[]; $times=$_POST['time_limit']??[]; $answers=$_POST['answer']??[]; $correct=$_POST['correct']??[]; $answerIds=$_POST['answer_id']??[]; $answerImageUrls=$_POST['answer_image_url']??[]; $answerImageClear=$_POST['answer_image_clear']??[];
            $submittedTitle=$title;
            $submittedQuestions=[];
            foreach((array)$prompts as $i=>$prompt){
                $rawAnswers=is_array($answers[$i]??null)?$answers[$i]:[];
                $correctIndex=(int)($correct[$i]??0);
                $submittedAnswerRows=[];
                foreach($rawAnswers as $j=>$text){
                    $answerId=(int)($answerIds[$i][$j]??0);$answerImage=(string)($answerImageUrls[$i][$j]??'');$clearAnswerImage=(string)($answerImageClear[$i][$j]??'')==='1';
                    if(!$clearAnswerImage&&$action==='live-edit'&&$answerId>0){$oldImageQ=db()->prepare('SELECT a.image_url FROM live_quiz_answers a JOIN live_quiz_questions q ON q.id=a.question_id WHERE a.id=? AND q.quiz_id=? LIMIT 1');$oldImageQ->execute([$answerId,$id]);$oldImage=(string)($oldImageQ->fetchColumn()?:'');if($answerImage===''&&$oldImage!=='')$answerImage=$oldImage;}
                    $submittedAnswerRows[]=['id'=>$answerId,'answer_text'=>(string)$text,'is_correct'=>(int)$j===$correctIndex,'image_url'=>$answerImage];
                }
                $submittedQuestions[]=['prompt'=>(string)$prompt,'image_url'=>(string)($images[$i]??''),'time_limit'=>(int)($times[$i]??20),'answers'=>$submittedAnswerRows];
            }
            if($title==='')$title='QuizSpace Live'; if(!is_array($prompts))$prompts=[$prompts]; $valid=[];$uploadFailure='';$uploadedImagePaths=[];
            foreach($prompts as $i=>$p){
                $p=trim((string)$p); $rawAnswers=is_array($answers[$i]??null)?$answers[$i]:[]; $aa=[]; $ci=null; $postedCorrect=(int)($correct[$i]??0); $imageUrl=trim((string)($images[$i]??''));
                try { $uploadedImage=upload_image('image_file_'.$i); if($uploadedImage){$imageUrl=$uploadedImage;$uploadedImagePaths[]=$uploadedImage;} }
                catch(Throwable $uploadException){$uploadFailure=$uploadException->getMessage();break;}
                foreach($rawAnswers as $answerIndex=>$answerText){
                    $answerText=trim((string)$answerText);if($answerText==='')continue;if((int)$answerIndex===$postedCorrect)$ci=count($aa);
                    $answerImage=trim((string)($answerImageUrls[$i][$answerIndex]??''));
                    $clearAnswerImage=(string)($answerImageClear[$i][$answerIndex]??'')==='1';if($clearAnswerImage)$answerImage='';
                    if($answerImage!==''&&(!filter_var($answerImage,FILTER_VALIDATE_URL)||!in_array(strtolower((string)parse_url($answerImage,PHP_URL_SCHEME)),['http','https'],true)))$answerImage='';
                    $oldAnswerId=(int)($answerIds[$i][$answerIndex]??0);
                    if(!$clearAnswerImage&&$action==='live-edit'&&$oldAnswerId>0){$oldAnswerQuery=db()->prepare('SELECT a.image_url FROM live_quiz_answers a JOIN live_quiz_questions q ON q.id=a.question_id WHERE a.id=? AND q.quiz_id=? LIMIT 1');$oldAnswerQuery->execute([$oldAnswerId,$id]);$oldAnswerPath=$oldAnswerQuery->fetchColumn();if($oldAnswerPath && $answerImage==='')$answerImage=(string)$oldAnswerPath;}
                    try{$uploadedAnswerImage=upload_image('answer_image_file_'.$i.'_'.$answerIndex);if($uploadedAnswerImage){$answerImage=$uploadedAnswerImage;$uploadedImagePaths[]=$uploadedAnswerImage;}}
                    catch(Throwable $answerUploadError){$uploadFailure=$answerUploadError->getMessage();break;}
                    $aa[]=['text'=>$answerText,'image'=>$answerImage];
                }
                if($uploadFailure!=='') break;
                if($p!==''&&count($aa)>=2){
                    if($ci===null)$ci=0;
                    $valid[]=[$p,$imageUrl,max(5,min(120,(int)($times[$i]??20))),$aa,$ci];
                }
            }
            if($uploadFailure!=='') { foreach($uploadedImagePaths as $path) delete_file($path); flash('Не вдалося завантажити зображення: '.$uploadFailure); }
            elseif(!$valid) { foreach($uploadedImagePaths as $path) delete_file($path); flash('Додайте хоча б одне питання з двома відповідями.'); }
            else{
                $usedImagePaths=[];foreach($valid as $validItem){if(!empty($validItem[1])&&str_starts_with($validItem[1],'public/uploads/'))$usedImagePaths[]=$validItem[1];foreach($validItem[3] as $validAnswer){if(!empty($validAnswer['image'])&&str_starts_with($validAnswer['image'],'public/uploads/'))$usedImagePaths[]=$validAnswer['image'];}}
                foreach(array_diff($uploadedImagePaths,array_unique($usedImagePaths)) as $unusedPath)delete_file($unusedPath);
                db()->beginTransaction();
                try{
                    ensure_interaction_settings_schema();
                    $liveSettingsJson=!empty($_POST['interaction_settings_present'])?json_encode(qs_extract_interaction_settings_from_post($_POST,'live'),JSON_UNESCAPED_UNICODE):null;
                    $qz=db()->prepare('INSERT INTO live_quizzes(course_id,creator_id,title,interaction_settings_json) VALUES(?,?,?,?)');
                    $qz->execute([$courseId,$u['id'],mb_substr($title,0,180),$liveSettingsJson]); $qid=(int)db()->lastInsertId();
                    $iq=db()->prepare('INSERT INTO live_quiz_questions(quiz_id,prompt,image_url,time_limit,sort_order) VALUES(?,?,?,?,?)');
                    $ia=db()->prepare('INSERT INTO live_quiz_answers(question_id,answer_text,is_correct,sort_order,image_url) VALUES(?,?,?,?,?)');
                    foreach($valid as $n=>$item){
                        $iq->execute([$qid,$item[0],$item[1]!==''?$item[1]:null,$item[2],$n]); $qq=(int)db()->lastInsertId();
                        foreach($item[3] as $j=>$answerRow)$ia->execute([$qq,$answerRow['text'],$j===$item[4]?1:0,$j,$answerRow['image']!==''?$answerRow['image']:null]);
                    }
                    db()->commit(); redirect('live-quiz/'.$qid);
                }catch(Throwable $e){
                    if(db()->inTransaction())db()->rollBack(); foreach($uploadedImagePaths as $path)delete_file($path); flash('Не вдалося зберегти квіз: '.$e->getMessage());
                }
            }
        }
        $formQuiz=$submittedTitle!==null?['title'=>$submittedTitle]:null;
        view('live-create',['courseId'=>$courseId,'me'=>$u,'edit'=>false,'quiz'=>$formQuiz,'questions'=>$submittedQuestions??[]]);exit;
    }

    if($action==='live-edit' && $id){
        require_role('teacher','admin'); ensure_live_tables();
        $s=db()->prepare('SELECT * FROM live_quizzes WHERE id=?'); $s->execute([$id]); $quiz=$s->fetch();
        if(!$quiz||!can_manage_course((int)$quiz['course_id'],$u))exit('Forbidden');
        $qs=db()->prepare('SELECT * FROM live_quiz_questions WHERE quiz_id=? ORDER BY sort_order,id'); $qs->execute([$id]); $questions=$qs->fetchAll();
        foreach($questions as &$qq){
            $a=db()->prepare('SELECT * FROM live_quiz_answers WHERE question_id=? ORDER BY sort_order,id'); $a->execute([$qq['id']]); $qq['answers']=$a->fetchAll();
        } unset($qq);

        // Closed Cards is a single board with a JSON card deck, not a list of
        // ordinary Live questions. Detect the board even when an earlier generic
        // edit accidentally appended ordinary question rows to the same quiz.
        $closedCardsQuestionIndex = null;
        foreach ($questions as $questionIndex => $candidateQuestion) {
            // The deck payload is the source of truth. Older generic saves may
            // have left answer_mode='choice' even though the question is a card board.
            $candidatePayload = json_decode((string)($candidateQuestion['payload_json'] ?? ''), true);
            if (is_array($candidatePayload) && is_array($candidatePayload['cards'] ?? null)) {
                $closedCardsQuestionIndex = $questionIndex;
                if ((string)($candidateQuestion['answer_mode'] ?? '') !== 'closed_cards') {
                    db()->prepare("UPDATE live_quiz_questions SET answer_mode='closed_cards' WHERE id=? AND quiz_id=?")
                        ->execute([(int)$candidateQuestion['id'], (int)$id]);
                    $questions[$questionIndex]['answer_mode'] = 'closed_cards';
                }
                break;
            }
        }
        $isClosedCardsLive = $closedCardsQuestionIndex !== null;
        if ($isClosedCardsLive) {
            $boardQuestion = $questions[$closedCardsQuestionIndex];
            $boardPayload = json_decode((string)($boardQuestion['payload_json'] ?? ''), true);
            if (!is_array($boardPayload)) $boardPayload = [];
            $savedClosedCards = is_array($boardPayload['cards'] ?? null) ? $boardPayload['cards'] : [];
            $savedClosedCards = live_normalize_closed_cards($savedClosedCards);

            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                check_csrf();
                $title = trim((string)($_POST['title'] ?? ''));
                $timeLimit = max(30, min(600, (int)($_POST['time_limit'] ?? $boardQuestion['time_limit'] ?? 120)));
                $cardIds = is_array($_POST['card_id'] ?? null) ? array_values($_POST['card_id']) : [];
                $labels = is_array($_POST['card_label'] ?? null) ? array_values($_POST['card_label']) : [];
                $texts = is_array($_POST['card_text'] ?? null) ? array_values($_POST['card_text']) : [];
                $types = is_array($_POST['card_type'] ?? null) ? array_values($_POST['card_type']) : [];
                $optionsJsonInputs = is_array($_POST['card_options_json'] ?? null) ? array_values($_POST['card_options_json']) : [];
                $correctOptionInputs = is_array($_POST['card_correct_option_index'] ?? null) ? array_values($_POST['card_correct_option_index']) : [];
                $taskJsonInputs = is_array($_POST['card_task_json'] ?? null) ? array_values($_POST['card_task_json']) : [];
                $shuffleCards = !empty($_POST['shuffle_cards']);
                $audioUrls = is_array($_POST['card_audio_url'] ?? null) ? array_values($_POST['card_audio_url']) : [];
                $imageUrls = is_array($_POST['card_image_url'] ?? null) ? array_values($_POST['card_image_url']) : [];
                $clearImageIds = array_map('strval', (array)($_POST['clear_image_ids'] ?? []));
                $clearAudioIds = array_map('strval', (array)($_POST['clear_audio_ids'] ?? []));
                $oldCardsById = [];
                foreach ($savedClosedCards as $oldCard) $oldCardsById[(string)($oldCard['id'] ?? '')] = $oldCard;
                $preparedCards = [];
                $newUploads = [];
                $uploadError = '';

                try {
                    foreach ($cardIds as $i => $rawCardId) {
                        $cardId = trim((string)$rawCardId);
                        if ($cardId === '') $cardId = bin2hex(random_bytes(8));
                        $oldCard = $oldCardsById[$cardId] ?? [];
                        $typeInput = strtolower(trim((string)($types[$i] ?? ($oldCard['content_type'] ?? 'info'))));
                        if (!in_array($typeInput, ['info','question','fill','sentence','letters'], true)) $typeInput = 'info';
                        $type = in_array($typeInput, ['fill','sentence','letters'], true) ? 'task' : $typeInput;
                        $taskType = $type === 'task' ? $typeInput : '';
                        $label = trim((string)($labels[$i] ?? ($oldCard['question_text'] ?? '')));
                        $text = trim((string)($texts[$i] ?? ($oldCard['text_content'] ?? '')));

                        $image = trim((string)($imageUrls[$i] ?? ($oldCard['image_path'] ?? '')));
                        if (in_array($cardId, $clearImageIds, true)) $image = '';
                        $uploadField = 'card_image_file_'.$i;
                        $uploadedImage = upload_image($uploadField);
                        if ($uploadedImage !== null) { $image = $uploadedImage; $newUploads[] = $uploadedImage; }
                        if ($image !== '') {
                            $isLocalImage = str_starts_with($image, 'public/uploads/')
                                && preg_match('~^public/uploads/(?:backgrounds/)?[a-f0-9]{32,36}\.(?:jpg|jpeg|png|webp|gif)$~iD', $image);
                            $isRemoteImage = filter_var($image, FILTER_VALIDATE_URL)
                                && in_array(strtolower((string)parse_url($image, PHP_URL_SCHEME)), ['http','https'], true);
                            if (!$isLocalImage && !$isRemoteImage) {
                                throw new RuntimeException('Перевірте посилання на зображення картки #'.($i + 1).'.');
                            }
                        }

                        $audio = trim((string)($audioUrls[$i] ?? ($oldCard['audio_url'] ?? '')));
                        if (in_array($cardId, $clearAudioIds, true)) $audio = '';
                        $audioField = 'card_audio_file_'.$i;
                        if (isset($_FILES[$audioField]) && !empty($_FILES[$audioField]['name']) && (int)($_FILES[$audioField]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                            $audioUploadError = (int)($_FILES[$audioField]['error'] ?? UPLOAD_ERR_NO_FILE);
                            throw new RuntimeException($audioUploadError === UPLOAD_ERR_INI_SIZE || $audioUploadError === UPLOAD_ERR_FORM_SIZE
                                ? 'Аудіофайл перевищує дозволений розмір.'
                                : 'Не вдалося завантажити аудіофайл. Перевірте файл і повторіть спробу.');
                        }
                        $uploadedAudio = upload_audio($audioField);
                        if ($uploadedAudio !== null) { $audio = $uploadedAudio; $newUploads[] = $uploadedAudio; }
                        if ($audio !== '') {
                            $isLocalAudio = str_starts_with($audio, 'public/uploads/')
                                && preg_match('~^public/uploads/[a-f0-9]{24}\.(?:mp3|wav|ogg|webm|m4a)$~iD', $audio);
                            $isRemoteAudio = filter_var($audio, FILTER_VALIDATE_URL)
                                && in_array(strtolower((string)parse_url($audio, PHP_URL_SCHEME)), ['http','https'], true);
                            if (!$isLocalAudio && !$isRemoteAudio) {
                                throw new RuntimeException('Перевірте посилання на аудіо картки #'.($i + 1).'.');
                            }
                        }

                        $rawOptions = $optionsJsonInputs[$i] ?? null;
                        if (is_string($rawOptions)) {
                            $decodedOptions = json_decode($rawOptions, true);
                            $rawOptions = is_array($decodedOptions) ? $decodedOptions : [];
                        }
                        $options = array_values(array_filter(array_map(static fn($value) => trim((string)$value), (array)($rawOptions ?? ($oldCard['options'] ?? []))), static fn($value) => $value !== ''));
                        $correctIndex = $type === 'question'
                            ? (int)($correctOptionInputs[$i] ?? ($oldCard['correct_option_index'] ?? -1))
                            : -1;
                        $taskPayload = [];
                        if ($type === 'question') {
                            if ($label === '') throw new RuntimeException('У картці-запитанні заповніть текст запитання.');
                            if (count($options) < 2 || count($options) > 8 || !isset($options[$correctIndex])) {
                                throw new RuntimeException('У картці-запитанні потрібно 2–8 варіантів і позначена правильна відповідь.');
                            }
                            $text = '';
                        } elseif ($type === 'task') {
                            if ($label === '') throw new RuntimeException('Додайте інструкцію до інтерактивного завдання.');
                            $rawTask = $taskJsonInputs[$i] ?? '';
                            $decodedTask = is_string($rawTask) ? json_decode($rawTask, true) : null;
                            if (!is_array($decodedTask)) $decodedTask = (array)($oldCard['task_payload'] ?? []);
                            if ($taskType === 'fill') {
                                $sentenceTemplate = trim((string)($decodedTask['sentence_template'] ?? ''));
                                $correctAnswer = trim((string)($decodedTask['correct_answer'] ?? ''));
                                $taskOptions = array_values(array_filter(array_map(static fn($value) => trim((string)$value), (array)($decodedTask['options'] ?? [])), static fn($value) => $value !== ''));
                                $allowManual = !empty($decodedTask['allow_manual']);
                                if ($sentenceTemplate === '' || !preg_match('/_{3,}|\{\{blank\}\}/iu', $sentenceTemplate) || $correctAnswer === '') {
                                    throw new RuntimeException('У картці #'.($i + 1).' для вставки слова потрібні речення з пропуском і правильна відповідь.');
                                }
                                if (count($taskOptions) > 8 || (!$allowManual && (count($taskOptions) < 2 || !in_array($correctAnswer, $taskOptions, true)))) {
                                    throw new RuntimeException('У картці #'.($i + 1).' додайте 2–8 варіантів із правильною відповіддю або дозвольте ручне введення.');
                                }
                                $taskPayload = ['sentence_template'=>$sentenceTemplate,'correct_answer'=>$correctAnswer,'options'=>$taskOptions,'allow_manual'=>$allowManual];
                            } elseif ($taskType === 'sentence') {
                                $sentence = trim((string)($decodedTask['sentence'] ?? ''));
                                $words = preg_split('/\s+/u', $sentence, -1, PREG_SPLIT_NO_EMPTY) ?: [];
                                if ($sentence === '' || count($words) < 2) throw new RuntimeException('У картці #'.($i + 1).' введіть речення щонайменше з двох слів.');
                                $taskPayload = ['sentence'=>$sentence,'tokens'=>is_array($decodedTask['tokens'] ?? null) ? array_values($decodedTask['tokens']) : []];
                            } elseif ($taskType === 'letters') {
                                $correctAnswer = trim((string)($decodedTask['correct_answer'] ?? ''));
                                $letters = preg_split('//u', $correctAnswer, -1, PREG_SPLIT_NO_EMPTY) ?: str_split($correctAnswer);
                                if ($correctAnswer === '' || preg_match('/\s/u', $correctAnswer) || count($letters) < 2 || count($letters) > 32) throw new RuntimeException('У картці #'.($i + 1).' введіть одне слово довжиною 2–32 літери.');
                                $taskPayload = ['correct_answer'=>$correctAnswer,'letters'=>is_array($decodedTask['letters'] ?? null) ? array_values($decodedTask['letters']) : []];
                            }
                            $text = '';
                            $options = [];
                        } else {
                            // Legacy information cards sometimes stored their only content
                            // in the old back-side label. Move it inside the opened card.
                            if ($text === '' && $label !== '') $text = $label;
                            $label = '';
                            $options = [];
                            if ($text === '' && $image === '' && $audio === '') {
                                throw new RuntimeException('Картка #'.($i + 1).' порожня. Додайте текст, зображення або аудіо.');
                            }
                        }
                        $preparedCards[] = [
                            'id' => $cardId,
                            'card_number' => count($preparedCards) + 1,
                            'content_type' => $type,
                            'task_type' => $taskType,
                            'task_payload' => $taskPayload,
                            'question_text' => $label,
                            'text_content' => $text,
                            'image_path' => $image,
                            'audio_url' => $audio,
                            'options' => $options,
                            'correct_option_index' => $correctIndex,
                        ];
                    }
                    if (!$preparedCards) throw new RuntimeException('У наборі має залишитися щонайменше одна картка.');
                    if ($title === '') throw new RuntimeException('Вкажіть назву Live-квізу.');

                    $active = db()->prepare("SELECT COUNT(*) FROM live_sessions WHERE quiz_id=? AND status<>'finished'");
                    $active->execute([$id]);
                    if ((int)$active->fetchColumn() > 0) {
                        db()->prepare("UPDATE live_sessions SET status='finished', question_started_at=NULL WHERE quiz_id=? AND status<>'finished'")->execute([$id]);
                        flash('Активні сесії завершено, оскільки ви змінили вміст Live-гри.');
                    }

                    $preparedCards = live_normalize_closed_cards($preparedCards);
                    $payloadJson = json_encode(['cards'=>$preparedCards,'shuffle_cards'=>$shuffleCards], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    if ($payloadJson === false) throw new RuntimeException('Не вдалося сформувати дані карток.');
                    db()->beginTransaction();
                    try {
                        ensure_interaction_settings_schema();
                        $liveSettingsJson=!empty($_POST['interaction_settings_present'])?json_encode(qs_extract_interaction_settings_from_post($_POST,'live'),JSON_UNESCAPED_UNICODE):null;
                        if($liveSettingsJson!==null)db()->prepare('UPDATE live_quizzes SET title=?,interaction_settings_json=? WHERE id=?')->execute([mb_substr($title, 0, 180), $liveSettingsJson, $id]);
                        else db()->prepare('UPDATE live_quizzes SET title=? WHERE id=?')->execute([mb_substr($title, 0, 180), $id]);
                        db()->prepare("UPDATE live_quiz_questions SET prompt=?,time_limit=?,answer_mode='closed_cards',payload_json=? WHERE id=? AND quiz_id=?")
                            ->execute([$title, $timeLimit, $payloadJson, (int)$boardQuestion['id'], $id]);
                        $extraQuestionIds = [];
                        foreach ($questions as $candidateQuestion) {
                            if ((int)$candidateQuestion['id'] !== (int)$boardQuestion['id']) $extraQuestionIds[] = (int)$candidateQuestion['id'];
                        }
                        if ($extraQuestionIds) {
                            $idPlaceholders = implode(',', array_fill(0, count($extraQuestionIds), '?'));
                            db()->prepare("DELETE FROM live_quiz_answers WHERE question_id IN ($idPlaceholders)")->execute($extraQuestionIds);
                            db()->prepare("DELETE FROM live_quiz_questions WHERE quiz_id=? AND id IN ($idPlaceholders)")->execute(array_merge([$id], $extraQuestionIds));
                        }
                        db()->commit();
                        flash('Закриті картки та тривалість Live-гри збережено.');
                        redirect('live-quiz/'.$id);
                    } catch (Throwable $saveError) {
                        if (db()->inTransaction()) db()->rollBack();
                        throw $saveError;
                    }
                } catch (Throwable $e) {
                    foreach ($newUploads as $path) {
                        if (str_starts_with($path, 'public/uploads/')) delete_file($path);
                    }
                    flash('Не вдалося зберегти закриті картки: '.$e->getMessage());
                    $quiz['title'] = $title !== '' ? $title : (string)$quiz['title'];
                    $boardQuestion['time_limit'] = $timeLimit;
                    // Preserve submitted text after validation failures; media URLs stay in their fields.
                    $postedCards = [];
                    foreach ($cardIds as $i => $rawCardId) {
                        $postedType = strtolower(trim((string)($types[$i] ?? 'info')));
                        $postedTask = json_decode((string)($taskJsonInputs[$i] ?? ''), true);
                        $postedCards[] = [
                            'id'=>(string)$rawCardId,
                            'card_number'=>$i+1,
                            'content_type'=>in_array($postedType, ['fill','sentence','letters'], true) ? 'task' : $postedType,
                            'task_type'=>in_array($postedType, ['fill','sentence','letters'], true) ? $postedType : '',
                            'task_payload'=>is_array($postedTask) ? $postedTask : (array)($oldCardsById[(string)$rawCardId]['task_payload'] ?? []),
                            'question_text'=>(string)($labels[$i] ?? ''),
                            'text_content'=>(string)($texts[$i] ?? ''),
                            'image_path'=>(string)($imageUrls[$i] ?? ''),
                            'audio_url'=>(string)($audioUrls[$i] ?? ''),
                            'options'=>(function() use ($optionsJsonInputs,$i,$oldCardsById,$rawCardId) { $raw=$optionsJsonInputs[$i]??null; if(is_string($raw)){ $decoded=json_decode($raw,true); if(is_array($decoded))return $decoded; } return (array)($oldCardsById[(string)$rawCardId]['options']??[]); })(),
                            'correct_option_index'=>(int)($correctOptionInputs[$i] ?? ($oldCardsById[(string)$rawCardId]['correct_option_index'] ?? -1)),
                        ];
                    }
                    $savedClosedCards = $postedCards ? live_normalize_closed_cards($postedCards) : $savedClosedCards;
                }
            } else {
                $shuffleCards = !empty($boardPayload['shuffle_cards']);
            }

            $boardQuestion['payload_json'] = json_encode(['cards'=>$savedClosedCards,'shuffle_cards'=>$shuffleCards], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            view('live-closed-cards-edit', [
                'quiz'=>$quiz,
                'questions'=>[$boardQuestion],
                'me'=>$u,
                'qsUploadMaxBytes'=>(int)($GLOBALS['qsUploadMaxBytes'] ?? 8388608),
            ]);
            exit;
        }

        $submittedQuestions=null; $submittedTitle=null;
        if($_SERVER['REQUEST_METHOD']==='POST'){
            check_csrf();
            $active=db()->prepare("SELECT COUNT(*) FROM live_sessions WHERE quiz_id=? AND status<>'finished'"); $active->execute([$id]);
            if((int)$active->fetchColumn()>0){
                db()->prepare("UPDATE live_sessions SET status='finished', question_started_at=NULL WHERE quiz_id=? AND status<>'finished'")->execute([$id]);
                flash('Активні сесії цього Live-квізу було завершено. Оновлення квізу збережено.');
            }
            $title=trim((string)($_POST['title']??'')); $prompts=$_POST['prompt']??[]; $images=$_POST['image_url']??[]; $times=$_POST['time_limit']??[]; $answers=$_POST['answer']??[]; $correct=$_POST['correct']??[]; $answerIds=$_POST['answer_id']??[]; $answerImageUrls=$_POST['answer_image_url']??[]; $answerImageClear=$_POST['answer_image_clear']??[];
            $submittedTitle=$title;
            $submittedQuestions=[];
            foreach((array)$prompts as $i=>$prompt){
                $rawAnswers=is_array($answers[$i]??null)?$answers[$i]:[];
                $correctIndex=(int)($correct[$i]??0);
                $submittedAnswerRows=[];
                foreach($rawAnswers as $j=>$text){
                    $answerId=(int)($answerIds[$i][$j]??0);$answerImage=(string)($answerImageUrls[$i][$j]??'');$clearAnswerImage=(string)($answerImageClear[$i][$j]??'')==='1';
                    if(!$clearAnswerImage&&$action==='live-edit'&&$answerId>0){$oldImageQ=db()->prepare('SELECT a.image_url FROM live_quiz_answers a JOIN live_quiz_questions q ON q.id=a.question_id WHERE a.id=? AND q.quiz_id=? LIMIT 1');$oldImageQ->execute([$answerId,$id]);$oldImage=(string)($oldImageQ->fetchColumn()?:'');if($answerImage===''&&$oldImage!=='')$answerImage=$oldImage;}
                    $submittedAnswerRows[]=['id'=>$answerId,'answer_text'=>(string)$text,'is_correct'=>(int)$j===$correctIndex,'image_url'=>$answerImage];
                }
                $submittedQuestions[]=['prompt'=>(string)$prompt,'image_url'=>(string)($images[$i]??''),'time_limit'=>(int)($times[$i]??20),'answers'=>$submittedAnswerRows];
            }
            if($title==='')$title='QuizSpace Live'; if(!is_array($prompts))$prompts=[$prompts]; $valid=[];$uploadFailure='';$uploadedImagePaths=[];
            foreach($prompts as $i=>$p){
                $p=trim((string)$p); $rawAnswers=is_array($answers[$i]??null)?$answers[$i]:[]; $aa=[]; $ci=null; $postedCorrect=(int)($correct[$i]??0); $imageUrl=trim((string)($images[$i]??''));
                try { $uploadedImage=upload_image('image_file_'.$i); if($uploadedImage){$imageUrl=$uploadedImage;$uploadedImagePaths[]=$uploadedImage;} }
                catch(Throwable $uploadException){$uploadFailure=$uploadException->getMessage();break;}
                foreach($rawAnswers as $answerIndex=>$answerText){
                    $answerText=trim((string)$answerText);if($answerText==='')continue;if((int)$answerIndex===$postedCorrect)$ci=count($aa);
                    $answerImage=trim((string)($answerImageUrls[$i][$answerIndex]??''));
                    $clearAnswerImage=(string)($answerImageClear[$i][$answerIndex]??'')==='1';if($clearAnswerImage)$answerImage='';
                    if($answerImage!==''&&(!filter_var($answerImage,FILTER_VALIDATE_URL)||!in_array(strtolower((string)parse_url($answerImage,PHP_URL_SCHEME)),['http','https'],true)))$answerImage='';
                    $oldAnswerId=(int)($answerIds[$i][$answerIndex]??0);
                    if(!$clearAnswerImage&&$action==='live-edit'&&$oldAnswerId>0){$oldAnswerQuery=db()->prepare('SELECT a.image_url FROM live_quiz_answers a JOIN live_quiz_questions q ON q.id=a.question_id WHERE a.id=? AND q.quiz_id=? LIMIT 1');$oldAnswerQuery->execute([$oldAnswerId,$id]);$oldAnswerPath=$oldAnswerQuery->fetchColumn();if($oldAnswerPath && $answerImage==='')$answerImage=(string)$oldAnswerPath;}
                    try{$uploadedAnswerImage=upload_image('answer_image_file_'.$i.'_'.$answerIndex);if($uploadedAnswerImage){$answerImage=$uploadedAnswerImage;$uploadedImagePaths[]=$uploadedAnswerImage;}}
                    catch(Throwable $answerUploadError){$uploadFailure=$answerUploadError->getMessage();break;}
                    $aa[]=['text'=>$answerText,'image'=>$answerImage];
                }
                if($uploadFailure!=='') break;
                if($p!==''&&count($aa)>=2){
                    if($ci===null)$ci=0;
                    $valid[]=[$p,$imageUrl,max(5,min(120,(int)($times[$i]??20))),$aa,$ci];
                }
            }
            if($uploadFailure!=='') { foreach($uploadedImagePaths as $path) delete_file($path); flash('Не вдалося завантажити зображення: '.$uploadFailure); }
            elseif(!$valid) { foreach($uploadedImagePaths as $path) delete_file($path); flash('Додайте хоча б одне питання з двома відповідями.'); }
            else{
                $usedImagePaths=[];foreach($valid as $validItem){if(!empty($validItem[1])&&str_starts_with($validItem[1],'public/uploads/'))$usedImagePaths[]=$validItem[1];foreach($validItem[3] as $validAnswer){if(!empty($validAnswer['image'])&&str_starts_with($validAnswer['image'],'public/uploads/'))$usedImagePaths[]=$validAnswer['image'];}}
                foreach(array_diff($uploadedImagePaths,array_unique($usedImagePaths)) as $unusedPath)delete_file($unusedPath);
                db()->beginTransaction();
                try{
                    ensure_interaction_settings_schema();
                    $liveSettingsJson=!empty($_POST['interaction_settings_present'])?json_encode(qs_extract_interaction_settings_from_post($_POST,'live'),JSON_UNESCAPED_UNICODE):null;
                    if($liveSettingsJson!==null)db()->prepare('UPDATE live_quizzes SET title=?,interaction_settings_json=? WHERE id=?')->execute([mb_substr($title,0,180),$liveSettingsJson,$id]);
                    else db()->prepare('UPDATE live_quizzes SET title=? WHERE id=?')->execute([mb_substr($title,0,180),$id]);
                    /* Existing sessions keep their historical snapshot; the saved quiz itself is replaced. */
                    $oldQ=db()->prepare('SELECT id FROM live_quiz_questions WHERE quiz_id=?'); $oldQ->execute([$id]);
                    $oldIds=array_column($oldQ->fetchAll(),'id');
                    if($oldIds){
                        $in=implode(',',array_fill(0,count($oldIds),'?'));
                        db()->prepare("DELETE FROM live_quiz_answers WHERE question_id IN ($in)")->execute($oldIds);
                    }
                    db()->prepare('DELETE FROM live_quiz_questions WHERE quiz_id=?')->execute([$id]);
                    $iq=db()->prepare('INSERT INTO live_quiz_questions(quiz_id,prompt,image_url,time_limit,sort_order) VALUES(?,?,?,?,?)');
                    $ia=db()->prepare('INSERT INTO live_quiz_answers(question_id,answer_text,is_correct,sort_order,image_url) VALUES(?,?,?,?,?)');
                    foreach($valid as $n=>$item){
                        $iq->execute([$id,$item[0],$item[1]!==''?$item[1]:null,$item[2],$n]); $qq=(int)db()->lastInsertId();
                        foreach($item[3] as $j=>$answerRow)$ia->execute([$qq,$answerRow['text'],$j===$item[4]?1:0,$j,$answerRow['image']!==''?$answerRow['image']:null]);
                    }
                    db()->commit(); flash('Live-квіз оновлено.'); redirect('live-quiz/'.$id);
                }catch(Throwable $e){
                    if(db()->inTransaction())db()->rollBack(); foreach($uploadedImagePaths as $path)delete_file($path); flash('Не вдалося оновити квіз: '.$e->getMessage());
                }
            }
        }
        if($submittedTitle!==null)$quiz['title']=$submittedTitle;
        view('live-create',['courseId'=>(int)$quiz['course_id'],'me'=>$u,'edit'=>true,'quiz'=>$quiz,'questions'=>$submittedQuestions??$questions]);exit;
    }

    if($action==='live-delete' && $id && $_SERVER['REQUEST_METHOD']==='POST'){
        require_role('teacher','admin'); ensure_live_tables(); check_csrf();
        $s=db()->prepare('SELECT * FROM live_quizzes WHERE id=?'); $s->execute([$id]); $quiz=$s->fetch();
        if(!$quiz||!can_manage_course((int)$quiz['course_id'],$u))exit('Forbidden');
        db()->beginTransaction();
        try{
            $sessions=db()->prepare('SELECT id FROM live_sessions WHERE quiz_id=?'); $sessions->execute([$id]); $sessionIds=array_column($sessions->fetchAll(),'id');
            if($sessionIds){
                $in=implode(',',array_fill(0,count($sessionIds),'?'));
                db()->prepare("DELETE FROM live_session_responses WHERE session_id IN ($in)")->execute($sessionIds);
                db()->prepare("DELETE FROM live_session_player_states WHERE session_id IN ($in)")->execute($sessionIds);
                db()->prepare("DELETE FROM live_session_players WHERE session_id IN ($in)")->execute($sessionIds);
                db()->prepare("DELETE FROM live_session_teams WHERE session_id IN ($in)")->execute($sessionIds);
                db()->prepare("DELETE FROM live_sessions WHERE id IN ($in)")->execute($sessionIds);
            }
            $questions=db()->prepare('SELECT id FROM live_quiz_questions WHERE quiz_id=?'); $questions->execute([$id]); $qids=array_column($questions->fetchAll(),'id');
            if($qids){
                $in=implode(',',array_fill(0,count($qids),'?'));
                db()->prepare("DELETE FROM live_quiz_answers WHERE question_id IN ($in)")->execute($qids);
                db()->prepare("DELETE FROM live_quiz_questions WHERE id IN ($in)")->execute($qids);
            }
            db()->prepare('DELETE FROM live_quizzes WHERE id=?')->execute([$id]); db()->commit();
            flash('Live-квіз видалено.'); redirect('course/'.(int)$quiz['course_id']);
        }catch(Throwable $e){
            if(db()->inTransaction())db()->rollBack(); flash('Не вдалося видалити квіз: '.$e->getMessage()); redirect('course/'.(int)$quiz['course_id']);
        }
    }

    if($action==='live-quiz' && $id){
        require_role('teacher','admin');
        $quiz=null;
        try {
            ensure_live_tables();
            $s=db()->prepare('SELECT * FROM live_quizzes WHERE id=?');$s->execute([$id]);$quiz=$s->fetch();
            if(!$quiz||!can_manage_course((int)$quiz['course_id'],$u))exit('Forbidden');
            $qs=db()->prepare('SELECT * FROM live_quiz_questions WHERE quiz_id=? ORDER BY sort_order,id');$qs->execute([$id]);$questions=$qs->fetchAll();
            view('live-quiz',['quiz'=>$quiz,'questions'=>$questions,'me'=>$u]);exit;
        } catch(Throwable $e) {
            error_log('[QuizSpace Live quiz page '.$id.'] '.$e->__toString());
            flash('Не вдалося відкрити Live-квіз: '.$e->getMessage());
            redirect(!empty($quiz['course_id'])?'course/'.(int)$quiz['course_id']:'home');
        }
    }

    if($action==='live-launch' && $id && $_SERVER['REQUEST_METHOD']==='POST'){
        require_role('teacher','admin');
        check_csrf();
        $quiz=null;
        $pdo=null;
        try {
            ensure_live_tables();
            $s=db()->prepare('SELECT * FROM live_quizzes WHERE id=?');$s->execute([$id]);$quiz=$s->fetch();
            if(!$quiz||!can_manage_course((int)$quiz['course_id'],$u))exit('Forbidden');
            require_live_room_capacity($u);
            $teamMode=(($_POST['team_mode']??'individual')==='teams')?'teams':'individual';
            $requestedTeamPlay=(string)($_POST['team_play_mode']??'parallel');
            $teamPlayMode=($teamMode==='teams'&&in_array($requestedTeamPlay,['parallel','relay','race'],true))?$requestedTeamPlay:'parallel';
            $distribution=(($_POST['team_distribution']??'auto')==='manual')?'manual':'auto';
            $teamCount=max(2,min(8,(int)($_POST['team_count']??2)));
            $pointsCorrect=max(0,min(1000,(int)($_POST['points_correct']??1000)));
            $wrongPenalty=0;
            $speedBonus=1;
            // Resolve preferences before opening the room transaction. user_preferences()
            // may create its table on a first visit; MySQL DDL implicitly commits transactions.
            $userAppearance=user_preferences($u);
            $pdo=db();$pdo->beginTransaction();
            $appearanceSnapshot=[
                'theme'=>(string)($userAppearance['theme']??'auto'),
                'background_path'=>(string)($userAppearance['background_path']??''),
                'background_size'=>(string)($userAppearance['background_size']??'cover'),
                'background_position'=>(string)($userAppearance['background_position']??'center center'),
                'background_overlay'=>(string)($userAppearance['background_overlay']??'0.32'),
                'background_attribution'=>(string)($userAppearance['background_attribution']??''),
            ];
            $appearanceJson=json_encode($appearanceSnapshot,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
            if($appearanceJson===false)$appearanceJson=null;
            $code=live_new_code();
            $pdo->prepare('INSERT INTO live_sessions(quiz_id,game_code,team_mode,team_play_mode,team_distribution,team_count,points_correct,speed_bonus,wrong_penalty,appearance_json) VALUES(?,?,?,?,?,?,?,?,?,?)')->execute([$id,$code,$teamMode,$teamPlayMode,$distribution,$teamCount,$pointsCorrect,$speedBonus,$wrongPenalty,$appearanceJson]);
            $sid=(int)$pdo->lastInsertId();
            if($teamMode==='teams'){
                $names=(array)($_POST['team_name']??[]);$colors=(array)($_POST['team_color']??[]);
                $insert=$pdo->prepare('INSERT INTO live_session_teams(session_id,name,color,sort_order) VALUES(?,?,?,?)');
                for($i=0;$i<$teamCount;$i++){
                    $name=trim((string)($names[$i]??''));if($name==='')$name='Команда '.($i+1);$name=mb_substr($name,0,60);
                    $color=strtoupper((string)($colors[$i]??''));
                    if(!preg_match('/^#[0-9A-F]{6}$/',$color))$color=['#E05252','#3685D6','#2F9D72','#9A63C8','#E28A35','#209DA5','#C44E8B','#718096'][$i];
                    $insert->execute([$sid,$name,$color,$i]);
                }
            }
            $pdo->commit();
            redirect('live-host/'.$sid);
        } catch(Throwable $e) {
            if($pdo instanceof PDO && $pdo->inTransaction())$pdo->rollBack();
            error_log('[QuizSpace Live launch '.$id.'] '.$e->__toString());
            flash('Не вдалося запустити гру: '.$e->getMessage());
            redirect(!empty($quiz['course_id'])?'live-quiz/'.$id:'home');
        }
    }

    if($action==='live-host' && $id){
        require_role('teacher','admin');ensure_live_tables();$s=db()->prepare('SELECT s.*,q.title,q.course_id,q.creator_id FROM live_sessions s JOIN live_quizzes q ON q.id=s.quiz_id WHERE s.id=?');$s->execute([$id]);$session=$s->fetch();if(!$session||!can_manage_course((int)$session['course_id'],$u))exit('Forbidden');
        // Render the lobby roster in the initial HTML so the teacher sees names
        // immediately, instead of waiting for the first background API poll.
        $initialPlayersQ=db()->prepare('SELECT p.id,p.nickname,p.avatar,p.team_id,p.joined_at,t.name AS team_name FROM live_session_players p LEFT JOIN live_session_teams t ON t.id=p.team_id AND t.session_id=p.session_id WHERE p.session_id=? ORDER BY p.joined_at,p.id');
        $initialPlayersQ->execute([$id]);$initialPlayers=$initialPlayersQ->fetchAll();
        view('live-host',['game'=>$session,'me'=>$u,'initial_players'=>$initialPlayers,'preferences'=>live_session_preferences($session)]);exit;
    }
    if($action==='live-host-api' && $id){
        require_role('teacher','admin');ensure_live_tables();header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');$s=db()->prepare('SELECT s.*,q.title,q.course_id,q.source_type AS source_type FROM live_sessions s JOIN live_quizzes q ON q.id=s.quiz_id WHERE s.id=?');$s->execute([$id]);$session=$s->fetch();if(!$session||!can_manage_course((int)$session['course_id'],$u)){http_response_code(403);echo json_encode(['error'=>'forbidden']);exit;}
        if(in_array(strtolower((string)($session['source_type']??'')), ['qa','question_answer','question-answer'], true)) live_ensure_qa_choice_snapshot((int)$session['quiz_id']);
        $isHostPost = $_SERVER['REQUEST_METHOD']==='POST';
        $liveHostCsrf = csrf();
        if($isHostPost && !hash_equals($liveHostCsrf, (string)($_POST['csrf'] ?? '')) && !live_player_same_origin_request()){
            http_response_code(419);echo json_encode(['action_error'=>'Сесія оновлена. Повторіть дію.','csrf'=>$liveHostCsrf],JSON_UNESCAPED_UNICODE);exit;
        }
        // Do not let a 1.4-second status poll block the teacher's other requests.
        if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
        $questionCountQ=db()->prepare('SELECT COUNT(*) FROM live_quiz_questions WHERE quiz_id=?');$questionCountQ->execute([(int)$session['quiz_id']]);$totalQuestions=(int)$questionCountQ->fetchColumn();
        $actionError=null;
        if($isHostPost){
            $act=(string)($_POST['action']??'');
            if($act==='assign_team' && $session['status']==='lobby' && ($session['team_mode']??'individual')==='teams' && ($session['team_distribution']??'auto')==='manual'){
                $playerId=(int)($_POST['player_id']??0);$teamId=(int)($_POST['team_id']??0);
                $checkPlayer=db()->prepare('SELECT id FROM live_session_players WHERE id=? AND session_id=?');$checkPlayer->execute([$playerId,$id]);
                $playerExists=(bool)$checkPlayer->fetchColumn();
                $teamExists=true;
                if($teamId>0){$checkTeam=db()->prepare('SELECT id FROM live_session_teams WHERE id=? AND session_id=?');$checkTeam->execute([$teamId,$id]);$teamExists=(bool)$checkTeam->fetchColumn();}
                if(!$playerExists||!$teamExists)$actionError='Гравця або команду не знайдено.';
                else db()->prepare('UPDATE live_session_players SET team_id=NULLIF(?,0) WHERE id=? AND session_id=?')->execute([$teamId,$playerId,$id]);
            }elseif($act==='update_team'&&$session['status']==='lobby'&&($session['team_mode']??'individual')==='teams'){
                $teamId=(int)($_POST['team_id']??0);$teamName=trim((string)($_POST['name']??''));$teamColor=strtoupper(trim((string)($_POST['color']??'')));
                if($teamId<1||$teamName===''||!preg_match('/^#[0-9A-F]{6}$/',$teamColor))$actionError='Перевірте назву та колір команди.';
                else{$teamCheck=db()->prepare('SELECT id FROM live_session_teams WHERE id=? AND session_id=?');$teamCheck->execute([$teamId,$id]);if(!$teamCheck->fetchColumn())$actionError='Команду не знайдено.';else db()->prepare('UPDATE live_session_teams SET name=?,color=? WHERE id=? AND session_id=?')->execute([mb_substr($teamName,0,60),$teamColor,$teamId,$id]);}
            }elseif($act==='start'&&$session['status']==='lobby'&&$totalQuestions>0){
                if(($session['team_mode']??'individual')==='teams'){
                    $teamCheck=db()->prepare('SELECT t.id,t.name,COUNT(p.id) members FROM live_session_teams t LEFT JOIN live_session_players p ON p.team_id=t.id AND p.session_id=t.session_id WHERE t.session_id=? GROUP BY t.id,t.name ORDER BY t.sort_order');$teamCheck->execute([$id]);$counts=$teamCheck->fetchAll();
                    $unassigned=db()->prepare('SELECT COUNT(*) FROM live_session_players WHERE session_id=? AND team_id IS NULL');$unassigned->execute([$id]);
                    if(count($counts)<2)$actionError='Потрібно щонайменше дві команди.';
                    elseif((int)$unassigned->fetchColumn()>0)$actionError='Розподіліть усіх учасників по командах.';
                    else{foreach($counts as $team){if((int)$team['members']<2){$actionError='У кожній команді має бути щонайменше два учасники. Перевірте команду «'.$team['name'].'».';break;}}}
                }
                if(!$actionError)db()->prepare("UPDATE live_sessions SET status='running',current_question=0,question_started_at=CURRENT_TIMESTAMP(6),intermission_until=NULL WHERE id=?")->execute([$id]);
            }elseif($act==='next'&&$session['status']==='running'){
                if($session['intermission_until']===null){
                    db()->prepare("UPDATE live_sessions SET question_started_at=NULL,intermission_until=DATE_ADD(CURRENT_TIMESTAMP(6),INTERVAL 6 SECOND) WHERE id=? AND status='running' AND intermission_until IS NULL")->execute([$id]);
                }else{
                    $remaining=(int)db()->query("SELECT GREATEST(0,TIMESTAMPDIFF(MICROSECOND,CURRENT_TIMESTAMP(6),'{$session['intermission_until']}'))")->fetchColumn();
                    if($remaining<=0){
                        $next=(int)$session['current_question']+1;
                        if($next<$totalQuestions)db()->prepare("UPDATE live_sessions SET current_question=?,question_started_at=CURRENT_TIMESTAMP(6),intermission_until=NULL WHERE id=? AND status='running'")->execute([$next,$id]);
                        else db()->prepare("UPDATE live_sessions SET status='finished',question_started_at=NULL,intermission_until=NULL WHERE id=?")->execute([$id]);
                    }
                }
            }elseif($act==='finish'){
                db()->prepare("UPDATE live_sessions SET status='finished',question_started_at=NULL,intermission_until=NULL WHERE id=?")->execute([$id]);
            }
            $s->execute([$id]);$session=$s->fetch();
        }
        $players=db()->prepare('SELECT id,nickname,avatar,score,team_id,joined_at,join_after_question FROM live_session_players WHERE session_id=? ORDER BY score DESC,joined_at');$players->execute([$id]);$playerRows=$players->fetchAll();
        $phase=($session['status']==='running'&&$session['intermission_until']!==null)?'intermission':$session['status'];
        $teamRows=[];
        if(($session['team_mode']??'individual')==='teams'){
            $teamQ=db()->prepare('SELECT t.id,t.name,t.color,t.sort_order,COUNT(p.id) member_count,COALESCE(SUM(p.score),0) score FROM live_session_teams t LEFT JOIN live_session_players p ON p.team_id=t.id AND p.session_id=t.session_id WHERE t.session_id=? GROUP BY t.id,t.name,t.color,t.sort_order ORDER BY score DESC,t.sort_order');$teamQ->execute([$id]);$teamRows=$teamQ->fetchAll();
        }
        $responseRows=[];
        if($session['status']!=='lobby'){
            $responsesQ=db()->prepare('SELECT r.player_id,r.question_id,r.answer_id,r.is_correct,r.points,r.correct_count,r.wrong_count,r.elapsed_seconds,q.prompt,q.answer_mode,q.payload_json,COALESCE(r.answer_text,a.answer_text) given_answer,ca.answer_text correct_answer FROM live_session_responses r JOIN live_quiz_questions q ON q.id=r.question_id LEFT JOIN live_quiz_answers a ON a.id=r.answer_id LEFT JOIN live_quiz_answers ca ON ca.question_id=q.id AND ca.is_correct=1 WHERE r.session_id=? ORDER BY q.sort_order,r.player_id');$responsesQ->execute([$id]);$responseRows=$responsesQ->fetchAll();
            $matchingAnswerCache=[];
            foreach($responseRows as &$responseRow){
                if(($responseRow['answer_mode']??'')==='matching'&&!empty($responseRow['payload_json'])){
                    $payload=json_decode((string)$responseRow['payload_json'],true);$parts=[];$questionId=(int)$responseRow['question_id'];
                    if(!isset($matchingAnswerCache[$questionId])){$answerQ=db()->prepare('SELECT id,answer_text FROM live_quiz_answers WHERE question_id=?');$answerQ->execute([$questionId]);$matchingAnswerCache[$questionId]=[];foreach($answerQ->fetchAll() as $ar)$matchingAnswerCache[$questionId][(int)$ar['id']]=(string)$ar['answer_text'];}
                    foreach((array)($payload['pairs']??[]) as $pair){$label=trim((string)($pair['prompt']??''));if($label==='')$label='Зображення';$right=(string)($pair['answer']??'');if($right==='')$right=$matchingAnswerCache[$questionId][(int)($pair['answer_id']??0)]??'';if($right!=='')$parts[]=$label.' → '.$right;}
                    $responseRow['correct_answer']=implode("\n",$parts);
                }
                unset($responseRow['answer_mode'],$responseRow['payload_json']);
            }
            unset($responseRow);
        }
        $question=null;$hostBoardPayload=[];$current=(int)$session['current_question'];$intermissionRemaining=0;
        if($phase==='intermission')$intermissionRemaining=max(0,(int)db()->query("SELECT CEIL(GREATEST(0,TIMESTAMPDIFF(MICROSECOND,CURRENT_TIMESTAMP(6),'{$session['intermission_until']}'))/1000000)")->fetchColumn());
        if($session['status']==='running'&&$current>=0&&$current<$totalQuestions){
            $questionQ=db()->prepare('SELECT * FROM live_quiz_questions WHERE quiz_id=? ORDER BY sort_order,id LIMIT 1 OFFSET ?');$questionQ->execute([(int)$session['quiz_id'],$current]);$question=$questionQ->fetch();
            if($question){$aa=db()->prepare('SELECT id,answer_text,is_correct,image_url FROM live_quiz_answers WHERE question_id=? ORDER BY sort_order,id');$aa->execute([$question['id']]);$question['answers']=$aa->fetchAll();$question['number']=$current+1;
                $hostMode=(string)($question['answer_mode']??'choice');
                $hostPayloadProbe=json_decode((string)($question['payload_json']??''),true);
                if(is_array($hostPayloadProbe)){
                    if(is_array($hostPayloadProbe['cards']??null))$hostMode='closed_cards';
                    elseif(is_array($hostPayloadProbe['slots']??null))$hostMode='find_pairs';
                    elseif(is_array($hostPayloadProbe['pairs']??null)&&$hostMode==='choice')$hostMode='matching';
                }
                if($hostMode!==(string)($question['answer_mode']??'choice')){
                    db()->prepare('UPDATE live_quiz_questions SET answer_mode=? WHERE id=? AND quiz_id=?')->execute([$hostMode,(int)$question['id'],(int)$session['quiz_id']]);
                    $question['answer_mode']=$hostMode;
                }
                if($hostMode==='matching'&&!empty($question['payload_json'])){
                    $payload=json_decode((string)$question['payload_json'],true);$payload=is_array($payload)?$payload:[];$hostBoardPayload=live_ensure_matching_keys((int)$question['id'],$payload);$pairs=is_array($hostBoardPayload['pairs']??null)?$hostBoardPayload['pairs']:[];$answerById=[];foreach($question['answers'] as $ar)$answerById[(string)$ar['id']]=$ar;$question['matching_left']=[];$question['matching_right']=[];
                    foreach($pairs as $pair){$leftImage=trim((string)($pair['prompt_image']??''));$question['matching_left'][]=['id'=>(string)($pair['left_id']??''),'prompt'=>(string)($pair['prompt']??''),'image_url'=>$leftImage!==''?asset_url($leftImage):null];$ar=$answerById[(string)($pair['answer_id']??'')]??null;if(!$ar)continue;$rightImage=trim((string)($pair['answer_image']??''));if($rightImage===''&&!empty($ar['image_url']))$rightImage=(string)$ar['image_url'];$question['matching_right'][]=['id'=>(string)($pair['right_id']??''),'answer_text'=>(string)$ar['answer_text'],'image_url'=>$rightImage!==''?asset_url($rightImage):null];}usort($question['matching_right'],static fn($left,$right)=>strcmp(sha1((string)$left['id']),sha1((string)$right['id'])));
                    $question['board_mode']='matching';unset($question['payload_json']);
                }elseif($hostMode==='find_pairs'&&!empty($question['payload_json'])){
                    $payload=json_decode((string)$question['payload_json'],true);$hostBoardPayload=is_array($payload)?$payload:[];$question['find_pairs_cards']=[];foreach((array)($payload['slots']??[]) as $slot){$image=trim((string)($slot['image']??''));$question['find_pairs_cards'][]=['id'=>(string)($slot['id']??''),'text'=>(string)($slot['text']??''),'image_url'=>$image!==''?asset_url($image):null];}$question['board_mode']='find_pairs';unset($question['payload_json']);
                }
                elseif($hostMode==='closed_cards'&&!empty($question['payload_json'])){$payload=json_decode((string)$question['payload_json'],true);$hostBoardPayload=is_array($payload)?$payload:[];$question['closed_cards']=[];$hostCards=live_order_closed_cards(live_normalize_closed_cards(is_array($payload['cards']??null)?$payload['cards']:[]),(int)$id,!empty($payload['shuffle_cards']));foreach($hostCards as $card){$question['closed_cards'][]=['id'=>(string)$card['id'],'card_number'=>(int)$card['card_number']];}$question['board_mode']='closed_cards';unset($question['payload_json']);}
                if($session['question_started_at']!==null)$question['remaining']=(int)db()->query("SELECT GREATEST(0, {$question['time_limit']} - FLOOR(TIMESTAMPDIFF(MICROSECOND, '{$session['question_started_at']}', CURRENT_TIMESTAMP(6))/1000000))")->fetchColumn();
                else $question['remaining']=0;
            }
        }
        $boardProgress=[];
        if($question&&in_array((string)($question['answer_mode']??''),['find_pairs','closed_cards','matching'],true)){
            $stateQ=db()->prepare('SELECT p.id,p.nickname,p.avatar,p.score,st.state_json FROM live_session_players p LEFT JOIN live_session_player_states st ON st.session_id=p.session_id AND st.player_id=p.id AND st.question_id=? WHERE p.session_id=? ORDER BY p.score DESC,p.joined_at');$stateQ->execute([(int)$question['id'],$id]);
            $answeredPlayers=[];foreach($responseRows as $response){if((int)$response['question_id']===(int)$question['id'])$answeredPlayers[(int)$response['player_id']]=true;}
            $answerById=[];foreach((array)($question['answers']??[]) as $answerRow)$answerById[(string)$answerRow['id']]=$answerRow;
            foreach($stateQ->fetchAll() as $row){
                $state=json_decode((string)($row['state_json']??'{}'),true);if(!is_array($state))$state=[];
                $playerId=(int)$row['id'];$progress=['player_id'=>$playerId,'nickname'=>(string)$row['nickname'],'avatar'=>(string)($row['avatar']??'👤'),'score'=>(int)$row['score'],'answered'=>isset($answeredPlayers[$playerId]),'elapsed_seconds'=>max(0,(int)($question['time_limit']??0)-(int)($question['remaining']??0))];
                if(($question['answer_mode']??'')==='find_pairs'){
                    $payload=$hostBoardPayload;$slots=is_array($payload['slots']??null)?$payload['slots']:[];$matchedKeys=array_values(array_unique(array_map('strval',(array)($state['matched_pair_keys']??[]))));$openSlots=array_values(array_map('strval',(array)($state['open_slots']??[])));$cards=[];
                    foreach($slots as $slot){$slotId=(string)($slot['id']??'');$matched=in_array((string)($slot['pair_key']??''),$matchedKeys,true);$open=$matched||in_array($slotId,$openSlots,true);$image=$open?trim((string)($slot['image']??'')):'';$cards[]=['id'=>$slotId,'open'=>$open,'matched'=>$matched,'text'=>$open?(string)($slot['text']??''):'','image_url'=>$image!==''?asset_url($image):null];}
                    $totalPairs=(int)($payload['pair_count']??0);$found=count($matchedKeys);$complete=!empty($state['complete'])||($totalPairs>0&&$found>=$totalPairs);
                    $progress+=['found'=>$found,'total'=>$totalPairs,'moves'=>(int)($state['moves']??0),'complete'=>$complete,'answered'=>$complete,'cards'=>$cards];
                }elseif(($question['answer_mode']??'')==='matching'){
                    $payload=$hostBoardPayload;$pairs=is_array($payload['pairs']??null)?$payload['pairs']:[];$mapping=is_array($state['mapping']??null)?$state['mapping']:[];$boardPairs=[];$rightByKey=[];
                    foreach($pairs as $rightPair){$answer=$answerById[(string)($rightPair['answer_id']??'')]??null;if(!$answer)continue;$rightImage=trim((string)($rightPair['answer_image']??''));if($rightImage===''&&!empty($answer['image_url']))$rightImage=(string)$answer['image_url'];$rightByKey[(string)($rightPair['right_id']??'')]=['id'=>(string)($rightPair['right_id']??''),'text'=>(string)$answer['answer_text'],'image_url'=>$rightImage!==''?asset_url($rightImage):null];}
                    foreach($pairs as $pair){$leftId=(string)($pair['left_id']??'');$chosen=(string)($mapping[$leftId]??'');$expected=(string)($pair['right_id']??'');$leftImage=trim((string)($pair['prompt_image']??''));$selected=$chosen!==''?($rightByKey[$chosen]??null):null;
                        $boardPairs[]=['left'=>['id'=>$leftId,'text'=>(string)($pair['prompt']??''),'image_url'=>$leftImage!==''?asset_url($leftImage):null],'selected'=>$selected,'is_correct'=>$chosen!==''&&$expected!==''&&hash_equals($expected,$chosen)];
                    }
                    $matchedCount=count($mapping);$totalPairs=count($pairs);$complete=$totalPairs>0&&$matchedCount===$totalPairs&&isset($answeredPlayers[$playerId]);
                    $progress+=['matched'=>$matchedCount,'total'=>$totalPairs,'correct_pairs'=>count(array_filter($boardPairs,static fn($pair)=>!empty($pair['is_correct']))),'complete'=>$complete,'pairs'=>$boardPairs];
                }else{
                    $payload=$hostBoardPayload;$cards=live_order_closed_cards(live_normalize_closed_cards((array)($payload['cards']??[])),(int)$id,!empty($payload['shuffle_cards']));$cardLabels=[];$qCount=0;$cardIds=[];
                    foreach($cards as $card){$cardId=(string)$card['id'];$cardIds[]=$cardId;if(in_array($card['content_type'],['question','task'],true)){$qCount++;$cardLabels[$cardId]=(int)$card['card_number'];}}
                    $answerMap=(array)($state['answered_cards']??[]);$answerDetails=[];
                    foreach($answerMap as $cardId=>$answer){if(!is_array($answer))continue;$answerDetails[]=['card_number'=>$cardLabels[(string)$cardId]??0,'answer_text'=>(string)($answer['answer_text']??''),'correct_answer'=>(string)($answer['correct_answer']??''),'is_correct'=>!empty($answer['is_correct']),'points'=>(int)($answer['points']??0)];}
                    $viewedCards=live_normalize_card_id_list($state['viewed_cards']??($state['opened_cards']??[]));
                    $openedCards=live_normalize_card_id_list($state['opened_cards']??[]);
                    foreach($openedCards as $viewedId)if(!in_array($viewedId,$viewedCards,true))$viewedCards[]=$viewedId;
                    foreach($answerMap as $viewedId=>$savedAnswer)if(is_array($savedAnswer)&&!in_array((string)$viewedId,$viewedCards,true))$viewedCards[]=(string)$viewedId;
                    $openedCount=0;foreach($cardIds as $cardId)if(in_array($cardId,$viewedCards,true))$openedCount++;
                    $answeredCount=0;foreach($cardLabels as $cardId=>$unused)if(isset($answerMap[$cardId])&&is_array($answerMap[$cardId]))$answeredCount++;
                    $cardsById=[];foreach($cards as $cardRow)$cardsById[(string)$cardRow['id']]=$cardRow;$revealedCards=[];
                    foreach($viewedCards as $viewedId){if(!isset($cardsById[(string)$viewedId]))continue;$cardRow=$cardsById[(string)$viewedId];$image=trim((string)$cardRow['image_path']);$revealedCards[]=['id'=>(string)$cardRow['id'],'card_number'=>(int)$cardRow['card_number'],'content_type'=>(string)$cardRow['content_type'],'task_type'=>(string)$cardRow['task_type'],'task_payload'=>$cardRow['task_payload'],'question_text'=>(string)$cardRow['question_text'],'text_content'=>(string)$cardRow['text_content'],'image_url'=>$image!==''?asset_url($image):null,'options'=>$cardRow['options'],'correct_option_index'=>(int)$cardRow['correct_option_index']];}
                    $progress+=['opened'=>$openedCount,'answered'=>$answeredCount,'questions'=>$qCount,'complete'=>count($cardIds)>0&&$openedCount===count($cardIds)&&$answeredCount===$qCount,'answers'=>$answerDetails,'revealed_cards'=>$revealedCards];
                }
                $boardProgress[]=$progress;
            }
        }
        echo json_encode(['csrf'=>$liveHostCsrf,'status'=>$session['status'],'phase'=>$phase,'intermission_remaining'=>$intermissionRemaining,'players'=>$playerRows,'teams'=>$teamRows,'team_mode'=>$session['team_mode']??'individual','team_distribution'=>$session['team_distribution']??'auto','action_error'=>$actionError,'responses'=>$responseRows,'question'=>$question,'board_progress'=>$boardProgress,'total'=>$totalQuestions],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit;
    }

    /* ---------- Donatello Premium ---------- */
    if ($action==='subscribe') {
        $u=require_login(); ensure_premium_columns();
        // Reconcile immediately on every visit, so a completed donation activates Premium even
        // when the user closed the payment tab before returning to QuizSpace.
        donatello_sync_user((int)$u['id']);
        $fresh=db()->prepare('SELECT * FROM users WHERE id=? LIMIT 1');
        $fresh->execute([(int)$u['id']]);
        $u=$fresh->fetch() ?: $u;

        if ($_SERVER['REQUEST_METHOD']==='POST') {
            check_csrf();
            if (($u['role'] ?? '') !== 'teacher') { http_response_code(403); exit('Premium доступний лише вчителям.'); }
            if (!premium_enabled()) { flash('Premium тимчасово вимкнено адміністратором.'); redirect('subscribe'); }
            if (premium_active($u)) { flash('Premium уже активний до '.date('d.m.Y H:i', strtotime((string)$u['subscription_expires_at']))); redirect('subscribe'); }
            try {
                // Не создаём новый код, если у пользователя уже есть ожидающий платёж.
                $existingPending = db()->prepare("SELECT id FROM donatello_payments WHERE user_id=? AND status='pending' ORDER BY id DESC LIMIT 1");
                $existingPending->execute([(int)$u['id']]);
                if (!$existingPending->fetchColumn()) {
                    donatello_new_payment((int)$u['id']);
                }
                // POST -> Redirect -> GET: обновление страницы больше не повторяет POST.
                redirect('subscribe');
            } catch (Throwable $e) {
                flash('Не вдалося створити платіж: '.$e->getMessage());
                redirect('subscribe');
            }
        }

        $pending=null;
        $q=db()->prepare("SELECT * FROM donatello_payments WHERE user_id=? AND status='pending' ORDER BY id DESC LIMIT 1");
        $q->execute([(int)$u['id']]);
        $pending=$q->fetch() ?: null;
        view('teacher/subscribe',['me'=>$u,'premium_active'=>premium_active($u),'donatello'=>donatello_config(),'pending_payment'=>$pending]); exit;
    }

    /* ---------- Per-question answer check (server-verified, no attempt is created here) ---------- */
    if ($action==='exercise-check' && $_SERVER['REQUEST_METHOD']==='POST') {
        $checkUser=require_login();
        check_csrf();
        header('Content-Type: application/json; charset=utf-8');
        try {
            $mode=trim((string)($_POST['mode']??'quiz'));
            $quizId=(int)($_POST['quiz_id']??0);
            $itemId=(int)($_POST['item_id']??0);
            $given=(string)($_POST['answer']??'');
            $correct='';$courseId=0;$assignmentType='quiz';$source='';
            if ($mode==='quiz' || $mode==='true_false') {
                $q=db()->prepare("SELECT z.course_id,qa.answer_text FROM quizzes z JOIN questions x ON x.quiz_id=z.id JOIN quiz_answers qa ON qa.question_id=x.id AND qa.is_correct=1 WHERE z.id=? AND x.id=? LIMIT 1");
                $q->execute([$quizId,$itemId]);$row=$q->fetch();if(!$row)throw new RuntimeException('Питання не знайдено.');$courseId=(int)$row['course_id'];$correct=(string)$row['answer_text'];
            } elseif ($mode==='qa') {
                $q=db()->prepare("SELECT z.course_id,b.correct_answer FROM quizzes z JOIN bank_questions b ON b.quiz_id=z.id WHERE z.id=? AND z.quiz_type='qa' AND b.id=? LIMIT 1");
                $q->execute([$quizId,$itemId]);$row=$q->fetch();if(!$row)throw new RuntimeException('Питання не знайдено.');$courseId=(int)$row['course_id'];$correct=(string)$row['correct_answer'];
            } elseif ($mode==='fill') {
                $q=db()->prepare("SELECT z.course_id,b.correct_answer FROM quizzes z JOIN fill_blank_items b ON b.quiz_id=z.id WHERE z.id=? AND b.id=? AND z.quiz_type='fill' LIMIT 1");
                $q->execute([$quizId,$itemId]);$row=$q->fetch();if(!$row)throw new RuntimeException('Завдання не знайдено.');$courseId=(int)$row['course_id'];$correct=(string)$row['correct_answer'];
            } elseif ($mode==='sentence') {
                $q=db()->prepare("SELECT z.course_id,b.correct_sentence correct_answer FROM quizzes z JOIN sentence_builder_items b ON b.quiz_id=z.id WHERE z.id=? AND b.id=? AND z.quiz_type='sentence' LIMIT 1");
                $q->execute([$quizId,$itemId]);$row=$q->fetch();if(!$row)throw new RuntimeException('Завдання не знайдено.');$courseId=(int)$row['course_id'];$correct=(string)$row['correct_answer'];
            } elseif ($mode==='letters') {
                ensure_letter_builder_schema();
                $q=db()->prepare("SELECT z.course_id,b.correct_answer FROM quizzes z JOIN letter_builder_items b ON b.quiz_id=z.id WHERE z.id=? AND b.id=? AND z.quiz_type='letters' LIMIT 1");
                $q->execute([$quizId,$itemId]);$row=$q->fetch();if(!$row)throw new RuntimeException('Завдання не знайдено.');$courseId=(int)$row['course_id'];$correct=(string)$row['correct_answer'];
            } elseif ($mode==='matching') {
                $assignmentType='matching';$q=db()->prepare("SELECT s.course_id,p.answer correct_answer FROM matching_sets s JOIN matching_pairs p ON p.set_id=s.id WHERE s.id=? AND p.id=? LIMIT 1");
                $q->execute([$quizId,$itemId]);$row=$q->fetch();if(!$row)throw new RuntimeException('Пара не знайдена.');$courseId=(int)$row['course_id'];$correct=(string)$row['correct_answer'];
            } else {
                throw new RuntimeException('Перевірка для цього формату недоступна.');
            }
            if(!$courseId || !can_access_course($courseId,$checkUser) || !assignment_allows($quizId,$assignmentType,$checkUser)) {
                http_response_code(403);throw new RuntimeException('Це завдання недоступне для вашого облікового запису.');
            }
            if($mode==='fill'){
                $isCorrect=quiz_fill_answers_match($given,$correct);
            }else{
                $normalGiven=$mode==='letters'?quiz_letters_answer_key($given,$correct):quiz_text_key($given);
                $normalCorrect=quiz_text_key($correct);
                $isCorrect=$normalGiven!=='' && hash_equals($normalCorrect,$normalGiven);
            }
            echo json_encode(['ok'=>true,'correct'=>$isCorrect,'correct_answer'=>$correct],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        } catch (Throwable $e) {
            if(http_response_code()<400)http_response_code(400);
            echo json_encode(['ok'=>false,'error'=>$e->getMessage()],JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    /* ---------- Unified attempt save/result for every interactive mode ---------- */
    if($action==='attempt-save' && $id && $_SERVER['REQUEST_METHOD']==='POST'){
        $u=require_login();
        check_csrf();
        $mode=trim((string)($_POST['mode']??'quiz'));
        if ($mode === 'flashcards') ensure_flashcard_audio_schema();
        $raw=$_POST['answers']??'[]';
        $answers=json_decode((string)$raw,true);
        if(!is_array($answers))$answers=[];

        $courseId=0;$title='';$total=0;$correctMap=[];$promptMap=[];$answerKind='text';

        if(in_array($mode,['quiz','true_false'],true)){
            $s=db()->prepare("SELECT id,course_id,title FROM quizzes WHERE id=?");$s->execute([$id]);$material=$s->fetch();
            if(!$material)exit('Квиз не найден');
            $courseId=(int)$material['course_id'];$title=$material['title'];
            $s=db()->prepare("SELECT q.id,q.question_text,qa.answer_text,qa.is_correct FROM questions q JOIN quiz_answers qa ON qa.question_id=q.id WHERE q.quiz_id=? ORDER BY q.sort_order,q.id,qa.id");$s->execute([$id]);
            foreach($s->fetchAll() as $r){$qid=(int)$r['id'];$promptMap[$qid]=$r['question_text'];if(!isset($correctMap[$qid]))$correctMap[$qid]=[];if((int)$r['is_correct'])$correctMap[$qid]=$r['answer_text'];}
            $total=count($correctMap);
        }elseif($mode==='qa'){
            $s=db()->prepare("SELECT id,course_id,title FROM quizzes WHERE id=? AND quiz_type='qa'");$s->execute([$id]);$material=$s->fetch();if(!$material)exit('Квиз не найден');
            $courseId=(int)$material['course_id'];$title=$material['title'];
            $s=db()->prepare("SELECT id,question_text,correct_answer FROM bank_questions WHERE quiz_id=? ORDER BY id");$s->execute([$id]);
            foreach($s->fetchAll() as $r){$qid=(int)$r['id'];$promptMap[$qid]=$r['question_text'];$correctMap[$qid]=$r['correct_answer'];}
            $total=count($correctMap);
        }elseif($mode==='fill'){
            $s=db()->prepare("SELECT i.id,i.quiz_id,i.sentence_template,i.correct_answer,q.course_id,q.title FROM fill_blank_items i JOIN quizzes q ON q.id=i.quiz_id WHERE i.quiz_id=? ORDER BY i.sort_order,i.id");$s->execute([$id]);$rows=$s->fetchAll();if(!$rows)exit('Квиз не найден');
            $courseId=(int)$rows[0]['course_id'];$title=$rows[0]['title'];
            foreach($rows as $r){$qid=(int)$r['id'];$promptMap[$qid]=$r['sentence_template'];$correctMap[$qid]=$r['correct_answer'];}
            $total=count($correctMap);
        }elseif($mode==='sentence'){
            $s=db()->prepare("SELECT i.id,i.quiz_id,i.prompt,i.correct_sentence,q.course_id,q.title FROM sentence_builder_items i JOIN quizzes q ON q.id=i.quiz_id WHERE i.quiz_id=? ORDER BY i.sort_order,i.id");$s->execute([$id]);$rows=$s->fetchAll();if(!$rows)exit('Квиз не найден');
            $courseId=(int)$rows[0]['course_id'];$title=$rows[0]['title'];
            foreach($rows as $r){$qid=(int)$r['id'];$promptMap[$qid]=$r['prompt'];$correctMap[$qid]=$r['correct_sentence'];}
            $total=count($correctMap);
        }elseif($mode==='letters'){
            ensure_letter_builder_schema();
            $s=db()->prepare("SELECT i.id,i.quiz_id,i.prompt,i.correct_answer,q.course_id,q.title FROM letter_builder_items i JOIN quizzes q ON q.id=i.quiz_id WHERE i.quiz_id=? ORDER BY i.sort_order,i.id");$s->execute([$id]);$rows=$s->fetchAll();if(!$rows)exit('Квиз не найден');
            $courseId=(int)$rows[0]['course_id'];$title=$rows[0]['title'];
            foreach($rows as $r){$qid=(int)$r['id'];$promptMap[$qid]=$r['prompt'];$correctMap[$qid]=$r['correct_answer'];}
            $total=count($correctMap);
        }elseif($mode==='matching'){
            $s=db()->prepare("SELECT id,course_id,title FROM matching_sets WHERE id=?");$s->execute([$id]);$material=$s->fetch();if(!$material)exit('Вправа не знайдена');
            $courseId=(int)$material['course_id'];$title=$material['title'];
            $s=db()->prepare("SELECT id,prompt,answer FROM matching_pairs WHERE set_id=? ORDER BY id");$s->execute([$id]);
            foreach($s->fetchAll() as $r){$qid=(int)$r['id'];$promptMap[$qid]=$r['prompt'];$correctMap[$qid]=$r['answer'];}
            $total=count($correctMap);
        }elseif($mode==='flashcards'){
            $s=db()->prepare("SELECT id,course_id,title FROM quizzes WHERE id=? AND quiz_type='flashcards'");$s->execute([$id]);$material=$s->fetch();if(!$material)exit('Квиз не найден');
            $courseId=(int)$material['course_id'];$title=$material['title'];
            $s=db()->prepare("SELECT id,front_text,back_text FROM flashcards WHERE quiz_id=? ORDER BY id");$s->execute([$id]);
            foreach($s->fetchAll() as $r){$qid=(int)$r['id'];$promptMap[$qid]=$r['front_text'];$correctMap[$qid]=$r['back_text'];}
            $total=count($correctMap);$answerKind='view';
        }elseif($mode==='memory'){
            ensure_memory_game_mode_column();
            ensure_memory_card_content_columns();
            $s=db()->prepare("SELECT id,course_id,title FROM memory_sets WHERE id=? AND game_mode='flip'");$s->execute([$id]);$material=$s->fetch();if(!$material)exit('Набір не знайдено');
            $courseId=(int)$material['course_id'];$title=$material['title'];
            $s=db()->prepare("SELECT id,card_number,text_content,question_text,content_type,options_json,correct_option_index,task_type,task_json FROM memory_cards WHERE set_id=? ORDER BY card_number");$s->execute([$id]);
            $memoryCardMeta=[];
            foreach($s->fetchAll() as $r){
                $qid=(int)$r['id'];$rawType=(string)($r['content_type']??'info');$type=$rawType==='question'?'question':($rawType==='task'?'task':'info');
                $options=json_decode((string)($r['options_json']??'[]'),true);if(!is_array($options))$options=[];
                $correctIndex=$r['correct_option_index']!==null?(int)$r['correct_option_index']:-1;
                $taskPayload=json_decode((string)($r['task_json']??'{}'),true);if(!is_array($taskPayload))$taskPayload=[];
                $taskType=(string)($r['task_type']??'');
                $promptMap[$qid]=$type==='question'||$type==='task'?(string)($r['question_text']??''):'Картка #'.$r['card_number'];
                if($type==='question')$correctMap[$qid]=(string)($options[$correctIndex]??'');
                elseif($type==='task')$correctMap[$qid]=(string)($taskPayload['correct_answer']??$taskPayload['sentence']??'');
                else $correctMap[$qid]=(string)($r['text_content']??'');
                $memoryCardMeta[$qid]=['type'=>$type,'options'=>$options,'correct_index'=>$correctIndex,'text'=>(string)($r['text_content']??''),'task_type'=>$taskType,'task_payload'=>$taskPayload,'card_id'=>(string)$qid];
            }
            $total=count($correctMap);$answerKind='view';
        }elseif($mode==='pairs'){
            ensure_memory_game_mode_column();
            $s=db()->prepare("SELECT id,course_id,title FROM memory_sets WHERE id=? AND game_mode='pairs'");$s->execute([$id]);$material=$s->fetch();if(!$material)exit('Набір пар не знайдено');
            $courseId=(int)$material['course_id'];$title=$material['title'];
            $s=db()->prepare("SELECT id,card_number,text_content,image_path FROM memory_cards WHERE set_id=? ORDER BY card_number");$s->execute([$id]);
            foreach($s->fetchAll() as $r){$qid=(int)$r['id'];$promptMap[$qid]='Знайдена пара #'.$r['card_number'];$correctMap[$qid]=trim((string)$r['text_content'])!==''?$r['text_content']:'Зображення картки #'.$r['card_number'];}
            $total=count($correctMap);$answerKind='view';
        }else{exit('Неизвестный режим');}

        if(!$courseId || !can_access_course($courseId,$u))exit('Forbidden');
        if(!$correctMap || $total<1)exit('У завданні немає збережених питань або правильних відповідей.');
        $assignmentType = $mode==='matching' ? 'matching' : (in_array($mode,['memory','pairs'],true) ? 'memory' : 'quiz');
        if(!assignment_allows((int)$id,$assignmentType,$u))exit('Це завдання не призначене цьому учню.');

        $attemptType=$mode;
        $pdo=db();
        $pdo->beginTransaction();
        try {
            $st=$pdo->prepare('INSERT INTO attempts(student_id,course_id,type,material_id,total) VALUES(?,?,?,?,?)');
            $st->execute([$u['id'],$courseId,$attemptType,$id,$total]);$aid=(int)$pdo->lastInsertId();
            $score=0;
            $ins=$pdo->prepare('INSERT INTO result_answers(attempt_id,prompt,given_answer,correct_answer,is_correct) VALUES(?,?,?,?,?)');

        foreach($correctMap as $qid=>$correct){
            $given='';
            foreach($answers as $a){
                if((int)($a['id']??0)===$qid || (int)($a['question_id']??0)===$qid || (int)($a['item_id']??0)===$qid || (int)($a['pair_id']??0)===$qid || (int)($a['card_id']??0)===$qid){$given=(string)($a['answer']??$a['value']??'');break;}
            }
            $displayGiven=$given;$displayCorrect=(string)$correct;
            if($mode==='memory'&&isset($memoryCardMeta[$qid])&&$memoryCardMeta[$qid]['type']==='question'){
                $selectedIndex=filter_var($given,FILTER_VALIDATE_INT);
                $options=$memoryCardMeta[$qid]['options'];$correctIndex=(int)$memoryCardMeta[$qid]['correct_index'];
                $displayGiven=($selectedIndex!==false&&isset($options[$selectedIndex]))?(string)$options[$selectedIndex]:'Не вибрано';
                $displayCorrect=isset($options[$correctIndex])?(string)$options[$correctIndex]:'Правильну відповідь не налаштовано';
                $ok=$selectedIndex!==false&&$selectedIndex===$correctIndex&&isset($options[$selectedIndex]);
            }elseif($mode==='memory'&&isset($memoryCardMeta[$qid])&&$memoryCardMeta[$qid]['type']==='task'){
                $submittedTask=json_decode($given,true);if(!is_array($submittedTask))$submittedTask=[];
                $taskCard=['id'=>(string)$qid,'content_type'=>'task','task_type'=>$memoryCardMeta[$qid]['task_type'],'task_payload'=>$memoryCardMeta[$qid]['task_payload']];
                try{$checked=live_check_closed_card_task_answer($taskCard,$submittedTask);$ok=!empty($checked['is_correct']);$displayGiven=(string)$checked['answer_text'];$displayCorrect=(string)$checked['correct_answer'];}
                catch(Throwable $taskCheckError){$ok=false;$displayGiven=$given!==''?'Відповідь не завершена':'Не виконано';$displayCorrect=(string)($memoryCardMeta[$qid]['task_payload']['correct_answer']??$memoryCardMeta[$qid]['task_payload']['sentence']??'');}
            }elseif($mode==='fill'){
                $ok=quiz_fill_answers_match($given,(string)$correct);
            }elseif(in_array($mode,['sentence','letters','qa'],true)){
                $givenKey=$mode==='letters'?quiz_letters_answer_key($given,(string)$correct):quiz_text_key($given);
                $ok=$givenKey===quiz_text_key((string)$correct);
            }elseif($mode==='matching'){
                $ok=quiz_text_key($given)===quiz_text_key((string)$correct);
            }elseif($answerKind==='view'){
                $ok=(int)$given===1;
                $displayGiven=$given==='1'?'Переглянуто':'Не переглянуто';
            }else{
                $ok=strtolower(trim($given))===strtolower(trim((string)$correct));
            }
            if($ok)$score++;
            $ins->execute([$aid,$promptMap[$qid]??'', $displayGiven, $displayCorrect, $ok?1:0]);
        }
        $pdo->prepare('UPDATE attempts SET score=? WHERE id=?')->execute([$score,$aid]);
        $pdo->commit();
        if($mode==='memory')unset($_SESSION['qs_memory_deck_'.$id]);
        redirect('attempt-result/'.$aid);
        } catch(Throwable $e) {
            if($pdo->inTransaction())$pdo->rollBack();
            quizspace_log_failure('attempt-save-'.$mode, $e, ['stage'=>'attempt_result_transaction', 'task_id'=>$id]);
            throw $e;
        }
    }

    if($action==='attempt-result' && $id){
        $s=db()->prepare("SELECT a.*,COALESCE(q.title,m.title,ms.title,mem.title,c.title,'Результат') material_title
            FROM attempts a
            LEFT JOIN quizzes q ON q.id=a.material_id AND a.type IN ('quiz','true_false','truefalse','qa','fill','sentence','letters','flashcards')
            LEFT JOIN matching_sets m ON m.id=a.material_id AND a.type='matching'
            LEFT JOIN memory_sets ms ON ms.id=a.material_id AND a.type IN ('memory','pairs')
            LEFT JOIN roulette_sets mem ON mem.id=a.material_id AND a.type='roulette'
            LEFT JOIN courses c ON c.id=a.course_id AND a.type='bank'
            WHERE a.id=? AND a.student_id=?");$s->execute([$id,$u['id']]);$attempt=$s->fetch();
        if(!$attempt)exit('Результат не найден');
        $s=db()->prepare('SELECT * FROM result_answers WHERE attempt_id=? ORDER BY id');$s->execute([$id]);$results=$s->fetchAll();
        view('quiz/result',['attempt'=>$attempt,'results'=>$results,'me'=>$u]);exit;
    }


    /* ---------- Student-owned Code Lab projects and teacher review ---------- */
    if (in_array($action,['student-projects','student-project','teacher-projects','teacher-project','student-project-file'],true)) {
        $u=require_login();
        ensure_student_code_project_schema();
        $projectLanguages=['python','javascript','c','cpp','java','html'];
        $projectAllowedExtensions=['txt','md','pdf','doc','docx','odt','png','jpg','jpeg','gif','webp','py','c','h','cpp','hpp','java','js','ts','html','css','json','xml','csv','xlsx','zip'];
        $loadStudentTeachers=static function(int $studentId): array {
            $q=db()->prepare("SELECT DISTINCT t.id,t.name,t.email FROM course_members cm JOIN courses c ON c.id=cm.course_id JOIN users t ON t.id=c.teacher_id WHERE cm.student_id=? AND cm.status='active' AND t.role='teacher' ORDER BY t.name");
            $q->execute([$studentId]);
            return $q->fetchAll();
        };
        $saveProjectFiles=static function(int $projectId) use ($projectAllowedExtensions): ?string {
            $input=$_FILES['attachments']??null;
            if(!is_array($input)||!isset($input['name'])) return null;
            $names=is_array($input['name'])?$input['name']:[$input['name']];
            $temps=is_array($input['tmp_name']??null)?$input['tmp_name']:[$input['tmp_name']??''];
            $sizes=is_array($input['size']??null)?$input['size']:[$input['size']??0];
            $errors=is_array($input['error']??null)?$input['error']:[$input['error']??UPLOAD_ERR_NO_FILE];
            $pending=[];
            foreach($names as $i=>$originalName){
                $error=(int)($errors[$i]??UPLOAD_ERR_NO_FILE);
                if($error===UPLOAD_ERR_NO_FILE) continue;
                if($error!==UPLOAD_ERR_OK) return 'Не вдалося завантажити файл. Перевірте розмір файлу та налаштування сервера.';
                $name=basename((string)$originalName);
                $extension=strtolower(pathinfo($name,PATHINFO_EXTENSION));
                if(!in_array($extension,$projectAllowedExtensions,true)) return 'Недозволений тип файлу: '.e($name);
                if((int)($sizes[$i]??0)>50*1024*1024) return 'Кожен файл має бути не більшим за 50 МБ.';
                $tmp=(string)($temps[$i]??'');
                if($tmp===''||!is_uploaded_file($tmp)) return 'Завантажений файл не пройшов перевірку.';
                $pending[]=['tmp'=>$tmp,'name'=>$name,'extension'=>$extension];
            }
            if(!$pending) return null;
            $directory=__DIR__.'/public/uploads/project-files';
            if(!is_dir($directory)&&!mkdir($directory,0755,true)&&!is_dir($directory)) return 'Не вдалося створити каталог вкладень.';
            foreach($pending as $file){
                $stored=bin2hex(random_bytes(18)).'.'.$file['extension'];
                if(!move_uploaded_file($file['tmp'],$directory.'/'.$stored)) return 'Не вдалося зберегти один із файлів.';
                $safeName=preg_replace('/[\\x00-\\x1F\\x7F]/u','',basename($file['name']))??basename($file['name']);
                $safeName=substr($safeName,0,240);
                if(!preg_match('//u',$safeName)) $safeName=iconv('UTF-8','UTF-8//IGNORE',$safeName) ?: 'project-file';
                db()->prepare('INSERT INTO student_code_project_files(project_id,file_path,file_name) VALUES(?,?,?)')->execute([$projectId,'project-files/'.$stored,$safeName]);
            }
            return null;
        };

        if($action==='student-project-file'&&$id){
            $q=db()->prepare('SELECT f.file_path,f.file_name,p.student_id,p.shared_teacher_id FROM student_code_project_files f JOIN student_code_projects p ON p.id=f.project_id WHERE f.id=?');
            $q->execute([$id]);$file=$q->fetch();
            $isOwner=$file&&(int)$file['student_id']===(int)$u['id']&&($u['role']??'')==='student';
            $isAssignedTeacher=$file&&(int)($file['shared_teacher_id']??0)===(int)$u['id']&&in_array(($u['role']??''),['teacher','admin'],true);
            if(!$file||(!$isOwner&&!$isAssignedTeacher)){http_response_code(404);exit('Файл не знайдено.');}
            $relative=ltrim((string)$file['file_path'],'/');
            if($relative===''||str_contains($relative,'..')){http_response_code(404);exit('Файл не знайдено.');}
            $full=__DIR__.'/public/uploads/'.$relative;
            if(!is_file($full)){http_response_code(404);exit('Файл не знайдено.');}
            header('X-Content-Type-Options: nosniff');header('Content-Type: application/octet-stream');header('Content-Length: '.filesize($full));
            header('Content-Disposition: attachment; filename="'.rawurlencode(basename((string)$file['file_name'])).'"');readfile($full);exit;
        }

        if($action==='student-projects'){
            if(($u['role']??'')!=='student'){http_response_code(403);exit('Лише учень може створювати власні проєкти.');}
            if($_SERVER['REQUEST_METHOD']==='POST'){
                check_csrf();
                $title=trim((string)($_POST['title']??''));$language=(string)($_POST['language']??'python');$source=(string)($_POST['source_code']??'');
                if($title===''){flash('Введіть назву проєкту.');redirect('student-projects');}
                if(strlen($source)>200000){flash('Код проєкту не повинен перевищувати 200 КБ.');redirect('student-projects');}
                if(!in_array($language,$projectLanguages,true))$language='python';
                db()->prepare('INSERT INTO student_code_projects(student_id,title,language,source_code,review_status) VALUES(?,?,?,?,\'draft\')')->execute([(int)$u['id'],$title,$language,$source]);
                $projectId=(int)db()->lastInsertId();
                $uploadError=$saveProjectFiles($projectId);
                flash($uploadError?:'Проєкт створено. Його можна відкрити, доповнити файлами та надіслати викладачу на перевірку.');
                redirect('student-project/'.$projectId);
            }
            $q=db()->prepare('SELECT p.*,t.name teacher_name,t.email teacher_email,(SELECT COUNT(*) FROM student_code_project_files f WHERE f.project_id=p.id) file_count FROM student_code_projects p LEFT JOIN users t ON t.id=p.shared_teacher_id WHERE p.student_id=? ORDER BY p.updated_at DESC');
            $q->execute([(int)$u['id']]);
            view('student/projects',['projects'=>$q->fetchAll(),'me'=>$u]);exit;
        }

        if($action==='student-project'&&$id){
            if(($u['role']??'')!=='student'){http_response_code(403);exit('Forbidden');}
            $q=db()->prepare('SELECT * FROM student_code_projects WHERE id=? AND student_id=?');$q->execute([$id,(int)$u['id']]);$project=$q->fetch();
            if(!$project){http_response_code(404);exit('Проєкт не знайдено');}
            $teachers=$loadStudentTeachers((int)$u['id']);
            if(!empty($project['shared_teacher_id'])&&!array_filter($teachers,static fn($teacher)=>(int)$teacher['id']===(int)$project['shared_teacher_id'])){
                $legacyTeacher=db()->prepare("SELECT id,name,email FROM users WHERE id=? AND role='teacher' LIMIT 1");
                $legacyTeacher->execute([(int)$project['shared_teacher_id']]);
                if($legacyRow=$legacyTeacher->fetch())$teachers[]=$legacyRow;
            }
            if($_SERVER['REQUEST_METHOD']==='POST'){
                check_csrf();
                $title=trim((string)($_POST['title']??''));$language=(string)($_POST['language']??'python');$source=(string)($_POST['source_code']??'');$stdinData=(string)($_POST['stdin_data']??'');
                $teacherId=(int)($_POST['teacher_id']??0);$projectAction=(string)($_POST['project_action']??'save');
                if($title===''){flash('Введіть назву проєкту.');redirect('student-project/'.$id);}
                if(strlen($source)>200000){flash('Код проєкту не повинен перевищувати 200 КБ.');redirect('student-project/'.$id);}
                if(strlen($stdinData)>100000){flash('Дані консолі не повинні перевищувати 100 КБ.');redirect('student-project/'.$id);}
                if(!in_array($language,$projectLanguages,true))$language='python';
                if($teacherId>0){
                    $tq=db()->prepare("SELECT 1 FROM course_members cm JOIN courses c ON c.id=cm.course_id JOIN users t ON t.id=c.teacher_id WHERE cm.student_id=? AND cm.status='active' AND t.id=? AND t.role='teacher' LIMIT 1");
                    $tq->execute([(int)$u['id'],$teacherId]);
                    if(!$tq->fetchColumn()&&$teacherId!==(int)($project['shared_teacher_id']??0)){flash('Оберіть викладача одного з ваших активних курсів.');redirect('student-project/'.$id);}
                }
                if($projectAction==='submit_review'&&$teacherId<=0){flash('Спочатку оберіть викладача, якому надіслати проєкт.');redirect('student-project/'.$id);}
                $uploadError=$saveProjectFiles((int)$id);
                if($uploadError){flash($uploadError);redirect('student-project/'.$id);}
                $status=$projectAction==='submit_review'?'submitted':'draft';
                db()->prepare('UPDATE student_code_projects SET title=?,language=?,source_code=?,stdin_data=?,shared_teacher_id=?,review_status=?,submitted_at=CASE WHEN ?=\'submitted\' THEN NOW() ELSE NULL END,reviewed_by=NULL,reviewed_at=NULL WHERE id=? AND student_id=?')
                    ->execute([$title,$language,$source,$stdinData,$teacherId?:null,$status,$status,(int)$id,(int)$u['id']]);
                flash($status==='submitted'?'Проєкт надіслано викладачу на розгляд.':'Зміни в проєкті збережено.');
                redirect('student-project/'.$id);
            }
            $fq=db()->prepare('SELECT * FROM student_code_project_files WHERE project_id=? ORDER BY id DESC');$fq->execute([(int)$id]);$projectFiles=$fq->fetchAll();
            view('student/project-edit',['project'=>$project,'projectFiles'=>$projectFiles,'teachers'=>$teachers,'me'=>$u]);exit;
        }

        if($action==='teacher-projects'){
            if(!in_array(($u['role']??''),['teacher','admin'],true)){http_response_code(403);exit('Forbidden');}
            $q=db()->prepare("SELECT p.id,p.title,p.language,p.updated_at,p.review_status,p.submitted_at,s.name student_name,s.email student_email FROM student_code_projects p JOIN users s ON s.id=p.student_id WHERE p.shared_teacher_id=? AND p.review_status IN ('submitted','revision_requested','accepted') ORDER BY CASE p.review_status WHEN 'submitted' THEN 0 WHEN 'revision_requested' THEN 1 WHEN 'accepted' THEN 2 ELSE 3 END,p.updated_at DESC");
            $q->execute([(int)$u['id']]);view('teacher/projects',['projects'=>$q->fetchAll(),'me'=>$u]);exit;
        }

        if($action==='teacher-project'&&$id){
            if(!in_array(($u['role']??''),['teacher','admin'],true)){http_response_code(403);exit('Forbidden');}
            $q=db()->prepare('SELECT p.*,s.name student_name,s.email student_email FROM student_code_projects p JOIN users s ON s.id=p.student_id WHERE p.id=? AND p.shared_teacher_id=?');
            $q->execute([$id,(int)$u['id']]);$project=$q->fetch();
            if(!$project){http_response_code(404);exit('Проєкт не знайдено або учень не надіслав його вам.');}
            if($_SERVER['REQUEST_METHOD']==='POST'){
                check_csrf();$reviewStatus=(string)($_POST['review_status']??'');$feedback=trim((string)($_POST['teacher_feedback']??''));
                if(!in_array($reviewStatus,['accepted','revision_requested'],true)){flash('Оберіть результат перевірки.');redirect('teacher-project/'.$id);}
                if($reviewStatus==='revision_requested'&&$feedback===''){flash('Додайте коментар із поясненням, що потрібно виправити.');redirect('teacher-project/'.$id);}
                db()->prepare('UPDATE student_code_projects SET review_status=?,teacher_feedback=?,reviewed_by=?,reviewed_at=NOW() WHERE id=? AND shared_teacher_id=?')
                    ->execute([$reviewStatus,$feedback?:null,(int)$u['id'],(int)$id,(int)$u['id']]);
                flash($reviewStatus==='accepted'?'Проєкт прийнято.':'Проєкт повернуто учню на доопрацювання.');redirect('teacher-project/'.$id);
            }
            $fq=db()->prepare('SELECT * FROM student_code_project_files WHERE project_id=? ORDER BY id DESC');$fq->execute([(int)$id]);$projectFiles=$fq->fetchAll();
            view('teacher/project',['project'=>$project,'projectFiles'=>$projectFiles,'me'=>$u]);exit;
        }
    }

    if ($action==='home') {
        if($u['role']==='admin') redirect('admin/teachers');
        if($u['role']==='teacher') redirect('teacher/courses');
        $s=db()->prepare("SELECT c.*,u.name teacher_name FROM courses c JOIN course_members cm ON cm.course_id=c.id JOIN users u ON u.id=c.teacher_id WHERE cm.student_id=? AND cm.status='active' ORDER BY c.id DESC");
        $s->execute([$u['id']]); view('student/home',['courses'=>$s->fetchAll(),'me'=>$u]); exit;
    }

    if ($action==='admin' && ($parts[1]??'')==='premium') {
        require_role('admin'); ensure_premium_columns();
        if ($_SERVER['REQUEST_METHOD']==='POST') {
            check_csrf();
            if (($_POST['task'] ?? '') === 'sync_payments') {
                try {
                    $skipped = false;
                    $count = donatello_sync_pending_payments(null, 5, $skipped);
                    flash($skipped
                        ? 'Синхронизация уже выполняется или запускалась в течение последней минуты. Попробуйте позже.'
                        : "Синхронизация Donatello завершена. Активировано подписок: {$count}.");
                } catch (Throwable $e) {
                    flash('Не удалось синхронизировать платежи Donatello: '.$e->getMessage());
                }
                redirect('admin/premium');
            }
            $price=max(0.01,min(1000000,(float)str_replace(',','.',(string)($_POST['price']??50))));
            $days=max(1,min(3650,(int)($_POST['duration_days']??30)));
            $currency=strtoupper(trim((string)($_POST['currency']??'UAH')));
            $enabled=isset($_POST['enabled'])?'1':'0';
            if(!preg_match('/^[A-Z]{3}$/',$currency)) $currency='UAH';
            set_app_setting('premium_price_uah',number_format($price,2,'.',''));
            set_app_setting('premium_duration_days',(string)$days);
            set_app_setting('premium_currency',$currency);
            set_app_setting('premium_enabled',$enabled);
            flash('Настройки Premium сохранены.'); redirect('admin/premium');
        }
        $payments=db()->query("SELECT p.id,p.user_id,p.match_code,p.expected_amount,p.currency,p.status,p.donor_name,p.paid_amount,p.created_at,p.matched_at,u.name teacher_name,u.email teacher_email FROM donatello_payments p LEFT JOIN users u ON u.id=p.user_id ORDER BY p.id DESC LIMIT 100")->fetchAll();
        view('admin/premium',['me'=>$u,'settings'=>['price'=>premium_price(),'duration_days'=>premium_duration_days(),'currency'=>premium_currency(),'enabled'=>premium_enabled()],'payments'=>$payments,'donatello_ready'=>donatello_ready()]); exit;
    }

    if ($action==='admin' && ($parts[1]??'')==='teachers') {
        require_role('admin');
        $teachers=db()->query("SELECT u.id,u.name,u.email,u.created_at,COUNT(c.id) course_count FROM users u LEFT JOIN courses c ON c.teacher_id=u.id WHERE u.role='teacher' GROUP BY u.id ORDER BY u.name")->fetchAll();
        view('admin/teachers',['teachers'=>$teachers,'me'=>$u]); exit;
    }
    if ($action==='admin' && ($parts[1]??'')==='teacher' && $nestedId) {
        require_role('admin');
        ensure_flashcard_audio_schema();
        $id=$nestedId;
        $s=db()->prepare("SELECT id,name,email FROM users WHERE id=? AND role='teacher'"); $s->execute([$id]); $teacher=$s->fetch(); if(!$teacher) exit('Учитель не найден');
        $s=db()->prepare("SELECT c.*,
(SELECT COUNT(*) FROM quizzes q WHERE q.course_id=c.id AND COALESCE(q.quiz_type,'normal')='normal') normal_quiz_count,
(SELECT COUNT(*) FROM questions qq JOIN quizzes q2 ON q2.id=qq.quiz_id WHERE q2.course_id=c.id) question_count,
(SELECT COUNT(*) FROM quizzes qqa WHERE qqa.course_id=c.id AND qqa.quiz_type='qa') qa_quiz_count,
(SELECT COUNT(*) FROM flashcards f WHERE f.course_id=c.id AND f.quiz_id IS NULL) legacy_card_count,
(SELECT COUNT(*) FROM quizzes qg WHERE qg.course_id=c.id AND qg.quiz_type IN ('sentence','letters','fill','flashcards','true_false','qa')) interactive_quiz_count,
(SELECT COUNT(*) FROM matching_sets m WHERE m.course_id=c.id) matching_count
FROM courses c WHERE c.teacher_id=? ORDER BY c.id DESC"); $s->execute([$id]);
        view('admin/teacher',['teacher'=>$teacher,'courses'=>$s->fetchAll(),'me'=>$u]); exit;
    }

    if ($action==='teacher' && ($parts[1]??'')==='courses') {
        require_role('teacher','admin');
        if($u['role']==='admin') $courses=db()->query("SELECT c.*,u.name teacher_name,(SELECT COUNT(*) FROM course_members cm WHERE cm.course_id=c.id AND cm.status='active') students,
(SELECT COUNT(*) FROM quizzes q WHERE q.course_id=c.id AND COALESCE(q.quiz_type,'normal')='normal') normal_quiz_count,
(SELECT COUNT(*) FROM questions qq JOIN quizzes q2 ON q2.id=qq.quiz_id WHERE q2.course_id=c.id) question_count,
(SELECT COUNT(*) FROM quizzes qqa WHERE qqa.course_id=c.id AND qqa.quiz_type='qa') qa_quiz_count,
(SELECT COUNT(*) FROM quizzes qg WHERE qg.course_id=c.id AND qg.quiz_type IN ('sentence','letters','fill','flashcards','true_false','qa')) interactive_quiz_count,
(SELECT COUNT(*) FROM matching_sets m WHERE m.course_id=c.id) matching_count
FROM courses c JOIN users u ON u.id=c.teacher_id ORDER BY c.id DESC")->fetchAll();
        else { $s=db()->prepare("SELECT c.*,u.name teacher_name,(SELECT COUNT(*) FROM course_members cm WHERE cm.course_id=c.id AND cm.status='active') students,
(SELECT COUNT(*) FROM quizzes q WHERE q.course_id=c.id AND COALESCE(q.quiz_type,'normal')='normal') normal_quiz_count,
(SELECT COUNT(*) FROM questions qq JOIN quizzes q2 ON q2.id=qq.quiz_id WHERE q2.course_id=c.id) question_count,
(SELECT COUNT(*) FROM quizzes qqa WHERE qqa.course_id=c.id AND qqa.quiz_type='qa') qa_quiz_count,
(SELECT COUNT(*) FROM quizzes qg WHERE qg.course_id=c.id AND qg.quiz_type IN ('sentence','letters','fill','flashcards','true_false','qa')) interactive_quiz_count,
(SELECT COUNT(*) FROM matching_sets m WHERE m.course_id=c.id) matching_count
FROM courses c JOIN users u ON u.id=c.teacher_id WHERE c.teacher_id=? ORDER BY c.id DESC");$s->execute([$u['id']]);$courses=$s->fetchAll(); }
        view('teacher/courses',['courses'=>$courses,'me'=>$u]); exit;
    }

    if ($action==='course' && $id) {
        if(!can_access_course($id,$u)){http_response_code(403);exit('Нет доступа к курсу');}
        ensure_flashcard_audio_schema();
        $s=db()->prepare('SELECT c.*,u.name teacher_name,u.email teacher_email FROM courses c JOIN users u ON u.id=c.teacher_id WHERE c.id=?');$s->execute([$id]);$course=$s->fetch();if(!$course)exit('Курс не найден');

        $s=db()->prepare("SELECT q.*,COUNT(qq.id) question_count FROM quizzes q LEFT JOIN questions qq ON qq.quiz_id=q.id WHERE q.course_id=? AND COALESCE(q.quiz_type,'normal')='normal' GROUP BY q.id ORDER BY q.id DESC");$s->execute([$id]);$quizzes=$s->fetchAll();
        ensure_letter_builder_schema();
        $s=db()->prepare("SELECT q.id,q.title,q.quiz_type,
(SELECT COUNT(*) FROM sentence_builder_items s WHERE s.quiz_id=q.id) sentence_count,
(SELECT COUNT(*) FROM letter_builder_items li WHERE li.quiz_id=q.id) letter_count,
(SELECT COUNT(*) FROM fill_blank_items f WHERE f.quiz_id=q.id) fill_count,
(SELECT COUNT(*) FROM flashcards fc WHERE fc.quiz_id=q.id) card_count,
(SELECT COUNT(*) FROM bank_questions bq WHERE bq.quiz_id=q.id AND TRIM(bq.question_text)<>'' AND TRIM(bq.correct_answer)<>'') qa_count,
(SELECT COUNT(*) FROM questions qq WHERE qq.quiz_id=q.id) question_count
FROM quizzes q WHERE q.course_id=? AND q.quiz_type IN ('sentence','letters','fill','flashcards','qa','true_false') ORDER BY q.id DESC");$s->execute([$id]);$gameQuizzes=$s->fetchAll();
        $s=db()->prepare('SELECT * FROM bank_questions WHERE course_id=? ORDER BY id DESC');$s->execute([$id]);$bank=$s->fetchAll();
        $s=db()->prepare('SELECT * FROM flashcards WHERE course_id=? ORDER BY id DESC');$s->execute([$id]);$cards=$s->fetchAll();
        // Load matching exercises independently from other game modes. A correlated count
        // avoids GROUP BY differences between MySQL/MariaDB configurations.
        $s=db()->prepare('SELECT ms.id,ms.course_id,ms.title,ms.description,
            (SELECT COUNT(*) FROM matching_pairs mp WHERE mp.set_id=ms.id) AS pair_count
            FROM matching_sets ms WHERE ms.course_id=? ORDER BY ms.id DESC');
        $s->execute([$id]);$matching=$s->fetchAll();
        $s=db()->prepare('SELECT rs.*,COUNT(rg.id) segment_count FROM roulette_sets rs LEFT JOIN roulette_segments rg ON rg.roulette_id=rs.id WHERE rs.course_id=? GROUP BY rs.id ORDER BY rs.id DESC');$s->execute([$id]);$roulettes=$s->fetchAll();
        ensure_memory_game_mode_column();
        $s=db()->prepare("SELECT ms.*,COUNT(mc.id) card_count FROM memory_sets ms LEFT JOIN memory_cards mc ON mc.set_id=ms.id WHERE ms.course_id=? AND ms.game_mode='flip' GROUP BY ms.id ORDER BY ms.id DESC");$s->execute([$id]);$memorySets=$s->fetchAll();
        $s=db()->prepare("SELECT ms.*,COUNT(mc.id) card_count FROM memory_sets ms LEFT JOIN memory_cards mc ON mc.set_id=ms.id WHERE ms.course_id=? AND ms.game_mode='pairs' GROUP BY ms.id ORDER BY ms.id DESC");$s->execute([$id]);$pairSets=$s->fetchAll();
        ensure_free_assignment_columns();
        $s=db()->prepare("SELECT a.*, CASE WHEN a.content_type='quiz' THEN (SELECT q.quiz_type FROM quizzes q WHERE q.id=a.content_id) ELSE '' END AS quiz_type,
            CASE
              WHEN a.content_type='quiz' THEN (SELECT q.title FROM quizzes q WHERE q.id=a.content_id)
              WHEN a.content_type='memory' THEN (SELECT m.title FROM memory_sets m WHERE m.id=a.content_id)
              WHEN a.content_type='matching' THEN (SELECT m.title FROM matching_sets m WHERE m.id=a.content_id)
              WHEN a.content_type='roulette' THEN (SELECT r.title FROM roulette_sets r WHERE r.id=a.content_id)
              WHEN a.content_type='bank' THEN 'Банк Питання → Відповідь'
              WHEN a.content_type='flashcards' THEN 'Навчальні картки'
              WHEN a.content_type='free' THEN (SELECT fa.title FROM free_assignments fa WHERE fa.assignment_id=a.id)
              ELSE a.content_type END AS content_title,
            CASE WHEN a.content_type='free' THEN (SELECT fa.answer_mode FROM free_assignments fa WHERE fa.assignment_id=a.id) ELSE '' END AS free_answer_mode,
            CASE WHEN a.content_type='free' THEN (SELECT fa.assignment_kind FROM free_assignments fa WHERE fa.assignment_id=a.id) ELSE '' END AS free_assignment_kind,
            (SELECT COUNT(*) FROM assignment_students ast WHERE ast.assignment_id=a.id) student_count
            FROM assignments a WHERE a.course_id=? ".(($u['role']??'')==='student'?"AND EXISTS (SELECT 1 FROM assignment_students ast2 WHERE ast2.assignment_id=a.id AND ast2.student_id=".(int)$u['id'].")":"")." ORDER BY a.id DESC");
        $s->execute([$id]);$assignments=$s->fetchAll();
        $liveGames=[];
        if($u['role']!=='student'){
            ensure_live_tables();
            $s=db()->prepare('SELECT id,title,created_at FROM live_quizzes WHERE course_id=? ORDER BY id DESC LIMIT 50');
            $s->execute([$id]);$liveGames=$s->fetchAll();
        }

        view('course/show',['course'=>$course,'quizzes'=>$quizzes,'gameQuizzes'=>$gameQuizzes,'bank'=>$bank,'cards'=>$cards,'matching'=>$matching,'roulettes'=>$roulettes,'memorySets'=>$memorySets,'pairSets'=>$pairSets,'assignments'=>$assignments,'liveGames'=>$liveGames,'me'=>$u]);exit;
    }

    if ($action==='course-create') {
        require_role('teacher');
        if($_SERVER['REQUEST_METHOD']==='POST'){check_csrf();$title=trim($_POST['title']??'');if(!$title)flash('Введите название курса.');else{db()->prepare('INSERT INTO courses(teacher_id,title,description) VALUES(?,?,?)')->execute([$u['id'],$title,trim($_POST['description']??'')]);flash('Курс создан.');redirect('teacher/courses');}}
        view('course/form',['course'=>null,'me'=>$u]); exit;
    }
    if ($action==='course-edit' && $id) {
        require_role('teacher','admin');if(!can_manage_course($id,$u))exit('Forbidden');
        $s=db()->prepare('SELECT * FROM courses WHERE id=?');$s->execute([$id]);$course=$s->fetch();if(!$course)exit('Курс не найден');
        if($_SERVER['REQUEST_METHOD']==='POST'){check_csrf();db()->prepare('UPDATE courses SET title=?,description=? WHERE id=?')->execute([trim($_POST['title']),trim($_POST['description']),$id]);flash('Курс обновлён.');redirect('course/'.$id);}
        view('course/form',['course'=>$course,'me'=>$u]); exit;
    }

    if ($action==='delete' && $id) {
        require_role('teacher','admin');check_csrf();$type=$sub;$courseId=null;
        if($type==='assignment'){
            $q=db()->prepare('SELECT course_id FROM assignments WHERE id=?');$q->execute([$id]);$courseId=$q->fetchColumn();if(!$courseId||!can_manage_course((int)$courseId,$u))exit('Forbidden');
            db()->prepare('DELETE FROM assignment_students WHERE assignment_id=?')->execute([$id]);db()->prepare('DELETE FROM assignments WHERE id=?')->execute([$id]);flash('Назначение удалено.');redirect('course/'.$courseId);
        }
        if($type==='memory'){
            $q=db()->prepare('SELECT course_id FROM memory_sets WHERE id=?');$q->execute([$id]);$courseId=$q->fetchColumn();if(!$courseId||!can_manage_course((int)$courseId,$u))exit('Forbidden');
            $q=db()->prepare('SELECT image_path,audio_url FROM memory_cards WHERE set_id=?');$q->execute([$id]);foreach($q->fetchAll() as $r){delete_file($r['image_path']??null);delete_file($r['audio_url']??null);}
            db()->prepare('DELETE FROM memory_cards WHERE set_id=?')->execute([$id]);db()->prepare('DELETE FROM memory_sets WHERE id=?')->execute([$id]);flash('Набор карточек удалён.');redirect('course/'.$courseId);
        }
        if($type==='gamequiz'){
            $q=db()->prepare("SELECT course_id,quiz_type FROM quizzes WHERE id=? AND quiz_type IN ('sentence','letters','fill','flashcards','qa','true_false')");$q->execute([$id]);$g=$q->fetch();if(!$g||!can_manage_course((int)$g['course_id'],$u))exit('Forbidden');$courseId=(int)$g['course_id'];
            $pendingImages=[];
            if($g['quiz_type']==='sentence'){ $q=db()->prepare('SELECT audio_url,image_path FROM sentence_builder_items WHERE quiz_id=?');$q->execute([$id]);foreach($q->fetchAll() as $r){delete_file($r['audio_url']??null);if(!empty($r['image_path']))$pendingImages[]=$r['image_path'];}db()->prepare('DELETE FROM sentence_builder_words WHERE item_id IN (SELECT id FROM sentence_builder_items WHERE quiz_id=?)')->execute([$id]);db()->prepare('DELETE FROM sentence_builder_items WHERE quiz_id=?')->execute([$id]);}
            elseif($g['quiz_type']==='letters'){ ensure_letter_builder_schema(); $q=db()->prepare('SELECT image_path FROM letter_builder_items WHERE quiz_id=?');$q->execute([$id]);foreach($q->fetchAll() as $r)delete_file($r['image_path']??null);db()->prepare('DELETE FROM letter_builder_items WHERE quiz_id=?')->execute([$id]);}
            elseif($g['quiz_type']==='fill'){ $q=db()->prepare('SELECT audio_url,image_path FROM fill_blank_items WHERE quiz_id=?');$q->execute([$id]);foreach($q->fetchAll() as $r){delete_file($r['audio_url']??null);if(!empty($r['image_path']))$pendingImages[]=$r['image_path'];}db()->prepare('DELETE FROM fill_blank_options WHERE item_id IN (SELECT id FROM fill_blank_items WHERE quiz_id=?)')->execute([$id]);db()->prepare('DELETE FROM fill_blank_items WHERE quiz_id=?')->execute([$id]);}
            elseif($g['quiz_type']==='flashcards'){ ensure_flashcard_audio_schema(); $q=db()->prepare('SELECT front_image_path,back_image_path,front_audio_path,back_audio_path FROM flashcards WHERE quiz_id=?');$q->execute([$id]);foreach($q->fetchAll() as $r){delete_file($r['front_image_path']??null);delete_file($r['back_image_path']??null);delete_file($r['front_audio_path']??null);delete_file($r['back_audio_path']??null);}db()->prepare('DELETE FROM flashcards WHERE quiz_id=?')->execute([$id]);}
            elseif($g['quiz_type']==='qa'){$q=db()->prepare('SELECT image_path FROM bank_questions WHERE quiz_id=?');$q->execute([$id]);foreach($q->fetchAll() as $r){if(!empty($r['image_path']))$pendingImages[]=$r['image_path'];}db()->prepare('DELETE FROM bank_questions WHERE quiz_id=?')->execute([$id]);}
            elseif($g['quiz_type']==='true_false'){db()->prepare('DELETE FROM quiz_answers WHERE question_id IN (SELECT id FROM questions WHERE quiz_id=?)')->execute([$id]);db()->prepare('DELETE FROM questions WHERE quiz_id=?')->execute([$id]);}
            db()->prepare('DELETE FROM quizzes WHERE id=?')->execute([$id]);
            // Unlink only after the rows are gone, otherwise delete_file() still sees a reference.
            foreach($pendingImages as $oldPath) delete_file($oldPath);
            flash('Квиз удалён.');redirect('course/'.$courseId);
        }

        $map=['course'=>['courses','id'],'quiz'=>['quizzes','id'],'question'=>['bank_questions','id'],'flashcard'=>['flashcards','id'],'matching'=>['matching_sets','id'],'matching-pair'=>['matching_pairs','id'],'roulette'=>['roulette_sets','id']];
        if(!isset($map[$type]))exit('Неизвестный тип удаления');[$table,$pk]=$map[$type];

        if($type==='course'){$q=db()->prepare('SELECT id FROM courses WHERE id=?');$q->execute([$id]);$courseId=$q->fetchColumn();$ok=$courseId&&can_manage_course($id,$u);}
        else{
            $qm=['quiz'=>'SELECT c.teacher_id,c.id course_id FROM quizzes q JOIN courses c ON c.id=q.course_id WHERE q.id=?','question'=>'SELECT c.teacher_id,c.id course_id FROM bank_questions b JOIN courses c ON c.id=b.course_id WHERE b.id=?','flashcard'=>'SELECT c.teacher_id,c.id course_id FROM flashcards f JOIN courses c ON c.id=f.course_id WHERE f.id=?','matching'=>'SELECT c.teacher_id,c.id course_id FROM matching_sets m JOIN courses c ON c.id=m.course_id WHERE m.id=?','matching-pair'=>'SELECT c.teacher_id,c.id course_id FROM matching_pairs p JOIN matching_sets m ON m.id=p.set_id JOIN courses c ON c.id=m.course_id WHERE p.id=?','roulette'=>'SELECT c.teacher_id,c.id course_id FROM roulette_sets r JOIN courses c ON c.id=r.course_id WHERE r.id=?'];
            $q=db()->prepare($qm[$type]);$q->execute([$id]);$r=$q->fetch();$courseId=$r['course_id']??null;$ok=$r&&($u['role']==='admin'||(int)$r['teacher_id']===(int)$u['id']);
        }
        if(!$ok)exit('Forbidden');
        if($type==='matching'){$q=db()->prepare('SELECT prompt_image_path,answer_image_path FROM matching_pairs WHERE set_id=?');$q->execute([$id]);foreach($q->fetchAll() as $r)foreach($r as $v)delete_file($v);}
        if($type==='roulette'){$q=db()->prepare('SELECT image_path FROM roulette_segments WHERE roulette_id=?');$q->execute([$id]);foreach($q->fetchAll() as $r)delete_file($r['image_path']);}
        if($type==='quiz'){$q=db()->prepare('SELECT image_path FROM questions WHERE quiz_id=?');$q->execute([$id]);foreach($q->fetchAll() as $r)delete_file($r['image_path']);}
        db()->prepare("DELETE FROM {$table} WHERE {$pk}=?")->execute([$id]);flash('Удалено.');if($type==='course'){redirect('teacher/courses');}redirect('course/'.(int)$courseId);
    }


    if($action==='truefalse-create'){
        require_role('teacher','admin');$courseId=$id;
        if(!can_manage_course($courseId,$u))exit('Forbidden');
        if($_SERVER['REQUEST_METHOD']==='POST'){
            check_csrf();
            $title=trim($_POST['title']??'');
            $statements=$_POST['statement']??[];
            $answers=$_POST['correct']??[];
            if(!is_array($statements))$statements=[$statements];
            if(!is_array($answers))$answers=[$answers];
            if($title===''){flash('Введите название квиза.');redirect('truefalse-create/'.$courseId);}
            $valid=[];$postedIds=$_POST['item_id']??[];
            foreach($statements as $i=>$statement){
                $statement=trim((string)$statement);
                if($statement==='') continue;
                $correct=(($answers[$i]??'true')==='false')?'false':'true';
                $valid[]=['text'=>$statement,'correct'=>$correct,'id'=>(int)($postedIds[$i]??0),'sort'=>(int)$i,'file_index'=>(int)$i];
            }
            if(!$valid){flash('Добавьте хотя бы одно утверждение.');redirect('truefalse-create/'.$courseId);}
            $builderId=(int)($_POST['builder_id']??0);
            $uploadedTrueFalseImages=[];
            db()->beginTransaction();
            try{
                if($builderId){
                    $q0=db()->prepare("SELECT id,course_id FROM quizzes WHERE id=? AND quiz_type='true_false'");$q0->execute([$builderId]);$existingQ=$q0->fetch();
                    if(!$existingQ) throw new RuntimeException('Квиз не найден.');
                    $courseId=(int)$existingQ['course_id'];
                    if(!can_manage_course($courseId,$u)) throw new RuntimeException('Forbidden');
                    db()->prepare('UPDATE quizzes SET title=? WHERE id=?')->execute([$title,$builderId]);
                    $qid=$builderId;
                } else {
                    require_quiz_type_capacity($u,$courseId,'true_false');
                    db()->prepare("INSERT INTO quizzes(course_id,title,description,quiz_type) VALUES(?,?,?,'true_false')")->execute([$courseId,$title,'True / False']);
                    $qid=(int)db()->lastInsertId();
                }
                $keep=[];
                foreach($valid as $row){
                    $questionId=0;
                    if($row['id']){$ck=db()->prepare('SELECT id FROM questions WHERE id=? AND quiz_id=?');$ck->execute([$row['id'],$qid]);$questionId=(int)$ck->fetchColumn();}
                    if($questionId){db()->prepare('UPDATE questions SET question_text=?,sort_order=? WHERE id=? AND quiz_id=?')->execute([$row['text'],$row['sort'],$questionId,$qid]);}
                    else{db()->prepare('INSERT INTO questions(quiz_id,question_text,sort_order) VALUES(?,?,?)')->execute([$qid,$row['text'],$row['sort']]);$questionId=(int)db()->lastInsertId();}
                    // Optional local image per True/False statement. Empty file fields
                    // preserve an image already saved for this question.
                    $uploadedImage=upload_image('image_file_'.$row['file_index']);
                    if($uploadedImage){
                        $uploadedTrueFalseImages[]=$uploadedImage;
                        db()->prepare('UPDATE questions SET image_path=? WHERE id=? AND quiz_id=?')->execute([$uploadedImage,$questionId,$qid]);
                    }
                    $correct=$row['correct']==='true'?1:0;
                    foreach([['True',$correct],['False',1-$correct]] as $ans){$find=db()->prepare('SELECT id FROM quiz_answers WHERE question_id=? AND answer_text=? LIMIT 1');$find->execute([$questionId,$ans[0]]);$answerId=(int)$find->fetchColumn();if($answerId)db()->prepare('UPDATE quiz_answers SET is_correct=? WHERE id=?')->execute([$ans[1],$answerId]);else db()->prepare('INSERT INTO quiz_answers(question_id,answer_text,is_correct) VALUES(?,?,?)')->execute([$questionId,$ans[0],$ans[1]]);}
                    $keep[]=$questionId;
                }
                if($keep){$marks=implode(',',array_fill(0,count($keep),'?'));db()->prepare("DELETE qa FROM quiz_answers qa JOIN questions q ON q.id=qa.question_id WHERE q.quiz_id=? AND q.id NOT IN ($marks)")->execute(array_merge([$qid],$keep));db()->prepare("DELETE FROM questions WHERE quiz_id=? AND id NOT IN ($marks)")->execute(array_merge([$qid],$keep));}
                db()->commit();
            }catch(Throwable $e){
                if(db()->inTransaction())db()->rollBack();
                foreach($uploadedTrueFalseImages as $uploadedImagePath) delete_file($uploadedImagePath);
                error_log('[QuizSpace TrueFalse save] '.$e->__toString());
                flash('Не вдалося зберегти True / False: '.$e->getMessage());
                redirect('course/'.$courseId);
            }
            flash('Квиз True / False создан.');
            redirect('course/'.$courseId);
        }
        view('special/truefalse-form',['courseId'=>$courseId,'me'=>$u]);exit;
    }

    /* ---------- Universal builder auto-create + autosave ---------- */
    if ($action==='builder-autosave') {
        require_role('teacher','admin');
        if ($_SERVER['REQUEST_METHOD']!=='POST') { http_response_code(405); header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok'=>false,'error'=>'Method not allowed']); exit; }
        check_csrf(); header('Content-Type: application/json; charset=utf-8');
        $mode=trim((string)($_POST['builder_mode']??''));
        $entityId=(int)($_POST['builder_id']??0);
        $courseId=(int)($_POST['course_id']??0);
        $title=trim((string)($_POST['title']??$_POST['quiz_title']??''));
        $now=date('H:i:s');
        $defaultTitles=['truefalse'=>'Новий квіз «Правда чи хиба»','fill'=>'Новий квіз «Вставити пропущене слово»','sentence'=>'Новий квіз «Відновлення порядку слів»','flashcards'=>'Нові навчальні картки','letters'=>'Новий квіз «Скласти слово»','memory'=>'Новий набір закритих карток','matching'=>'Нова вправа на зіставлення','roulette'=>'Нова рулетка','legacy-flashcards'=>'Нові навчальні картки'];
        if($title==='') $title=$defaultTitles[$mode]??'Новый материал';
        try {
            $autosaveDb=db();
            $autosaveDb->beginTransaction();
            $newUrl=null;
            if(in_array($mode,['truefalse','fill','sentence','flashcards','letters'],true)) {
                if ($mode === 'flashcards') ensure_flashcard_audio_schema();
                if ($mode === 'letters') ensure_letter_builder_schema();
                if($entityId){$q=db()->prepare('SELECT * FROM quizzes WHERE id=?');$q->execute([$entityId]);$qz=$q->fetch();if(!$qz)throw new RuntimeException('Квиз не найден');$courseId=(int)$qz['course_id'];}
                if(!$courseId||!can_manage_course($courseId,$u))throw new RuntimeException('Forbidden');
                ensure_interaction_settings_schema();
                $type=['truefalse'=>'true_false','fill'=>'fill','sentence'=>'sentence','flashcards'=>'flashcards','letters'=>'letters'][$mode];
                $settingsJson=!empty($_POST['interaction_settings_present'])?json_encode(qs_extract_interaction_settings_from_post($_POST,$type),JSON_UNESCAPED_UNICODE):null;
                if(!$entityId){require_quiz_type_capacity($u,$courseId,$type);$desc='Автоматически созданный материал';db()->prepare('INSERT INTO quizzes(course_id,title,description,quiz_type,interaction_settings_json) VALUES(?,?,?,?,?)')->execute([$courseId,$title,$desc,$type,$settingsJson]);$entityId=(int)db()->lastInsertId();}
                else{if($settingsJson!==null)db()->prepare('UPDATE quizzes SET title=?,interaction_settings_json=? WHERE id=?')->execute([$title,$settingsJson,$entityId]);else db()->prepare('UPDATE quizzes SET title=? WHERE id=?')->execute([$title,$entityId]);}
                if($mode==='truefalse'){
                    $st=$_POST['statement']??[];$cor=$_POST['correct']??[];$keep=[];
                    if(!is_array($st))$st=[$st];if(!is_array($cor))$cor=[$cor];
                    $itemIds=[];
                    foreach($st as $i=>$text){$text=trim((string)$text);if($text==='')continue;$qid=(int)($_POST['item_id'][$i]??0);$correct=strtolower((string)($cor[$i]??'true'))==='true'?1:0;
                        if($qid){$ck=db()->prepare('SELECT id FROM questions WHERE id=? AND quiz_id=?');$ck->execute([$qid,$entityId]);$qid=(int)$ck->fetchColumn();}
                        if($qid){db()->prepare('UPDATE questions SET question_text=?,sort_order=? WHERE id=? AND quiz_id=?')->execute([$text,$i,$qid,$entityId]);}
                        else{db()->prepare('INSERT INTO questions(quiz_id,question_text,sort_order) VALUES(?,?,?)')->execute([$entityId,$text,$i]);$qid=(int)db()->lastInsertId();}
                        foreach([['True',$correct],['False',1-$correct]] as $ans){$find=db()->prepare('SELECT id FROM quiz_answers WHERE question_id=? AND answer_text=? LIMIT 1');$find->execute([$qid,$ans[0]]);$answerId=(int)$find->fetchColumn();if($answerId)db()->prepare('UPDATE quiz_answers SET is_correct=? WHERE id=?')->execute([$ans[1],$answerId]);else db()->prepare('INSERT INTO quiz_answers(question_id,answer_text,is_correct) VALUES(?,?,?)')->execute([$qid,$ans[0],$ans[1]]);}
                        $itemIds[$i]=$qid;
                    }
                    $GLOBALS['_qs_builder_item_ids']=$itemIds;
                    // Background autosave never deletes omitted rows; explicit form submission performs final pruning.
                    $newUrl=url('truefalse-create/'.$courseId);
                } elseif($mode==='fill') {
                    $items=$_POST['items']??null;
                    if(is_array($items)) {
                        $flat=$items;
                    } else {
                        $flat=[];$templates=$_POST['sentence_template']??[];$corrects=$_POST['correct_answer']??[];$opts=$_POST['options']??[];$modes=$_POST['answer_mode']??[];$ids=$_POST['item_id']??[];
                        foreach((array)$templates as $i=>$raw){$flat[$i]=['id'=>$ids[$i]??0,'sentence_template'=>$raw,'correct_answer'=>$corrects[$i]??'','options'=>$opts[$i]??[],'answer_mode'=>$modes[$i]??'choice'];}
                    }
                    $itemIds=[];
                    foreach($flat as $i=>$it){
                        $st=trim((string)($it['sentence_template']??''));$ca=trim((string)($it['correct_answer']??''));$am=in_array(($it['answer_mode']??'choice'),['choice','drag','type'],true)?$it['answer_mode']:'choice';$ops=$it['options']??[];$ops=is_array($ops)?array_values(array_filter(array_map('trim',$ops),fn($x)=>$x!=='')):[];$fid=(int)($it['id']??0);
                        if($st===''||$ca===''){if($fid)$itemIds[$i]=$fid;continue;}if(!$ops)$am='type';
                        $exists=false;if($fid){$ck=db()->prepare('SELECT id FROM fill_blank_items WHERE id=? AND quiz_id=?');$ck->execute([$fid,$entityId]);$exists=(bool)$ck->fetchColumn();}
                        if($exists){db()->prepare('UPDATE fill_blank_items SET sentence_template=?,correct_answer=?,answer_mode=?,sort_order=? WHERE id=? AND quiz_id=?')->execute([$st,$ca,$am,(int)$i,$fid,$entityId]);$itemId=$fid;}
                        else{db()->prepare('INSERT INTO fill_blank_items(quiz_id,sentence_template,correct_answer,answer_mode,sort_order) VALUES(?,?,?,?,?)')->execute([$entityId,$st,$ca,$am,(int)$i]);$itemId=(int)db()->lastInsertId();}
                        db()->prepare('DELETE FROM fill_blank_options WHERE item_id=?')->execute([$itemId]);foreach($ops as $j=>$op)db()->prepare('INSERT INTO fill_blank_options(item_id,option_text,is_correct,sort_order) VALUES(?,?,?,?)')->execute([$itemId,$op,strcasecmp($op,$ca)===0?1:0,$j]);$itemIds[$i]=$itemId;
                    }
                    $GLOBALS['_qs_builder_item_ids']=$itemIds;$newUrl=url('fill-quiz-edit/'.$entityId);
                } elseif($mode==='sentence') {
                    $prompts=$_POST['prompt']??[];$corrects=$_POST['correct_sentence']??[];$ids=$_POST['item_id']??[];$itemIds=[];$n=max(count((array)$prompts),count((array)$corrects));
                    for($i=0;$i<$n;$i++){$pr=trim((string)($prompts[$i]??''));$cs=trim((string)($corrects[$i]??''));$sid=(int)($ids[$i]??0);if($cs===''){if($sid)$itemIds[$i]=$sid;continue;}$exists=false;if($sid){$ck=db()->prepare('SELECT id FROM sentence_builder_items WHERE id=? AND quiz_id=?');$ck->execute([$sid,$entityId]);$exists=(bool)$ck->fetchColumn();}
                        if($exists){db()->prepare('UPDATE sentence_builder_items SET prompt=?,correct_sentence=?,sort_order=? WHERE id=? AND quiz_id=?')->execute([$pr,$cs,(int)$i,$sid,$entityId]);$itemId=$sid;}else{db()->prepare('INSERT INTO sentence_builder_items(quiz_id,prompt,correct_sentence,sort_order) VALUES(?,?,?,?)')->execute([$entityId,$pr,$cs,(int)$i]);$itemId=(int)db()->lastInsertId();}
                        db()->prepare('DELETE FROM sentence_builder_words WHERE item_id=?')->execute([$itemId]);$wi=0;foreach(preg_split('/\s+/',trim($cs)) as $word)if($word!=='')db()->prepare('INSERT INTO sentence_builder_words(item_id,word_text,word_order) VALUES(?,?,?)')->execute([$itemId,$word,$wi++]);$itemIds[$i]=$itemId;
                    }
                    $GLOBALS['_qs_builder_item_ids']=$itemIds;$newUrl=url('sentence-quiz-edit/'.$entityId);
                } elseif($mode==='flashcards') {
                    // Stable row IDs are preserved; background autosave never deletes/recreates cards.
                    $front=$_POST['front']??[];$back=$_POST['back']??[];$keys=$_POST['card_key']??[];$ids=$_POST['flashcard_id']??[];$fa=$_POST['front_audio_url']??[];$ba=$_POST['back_audio_url']??[];$efi=$_POST['existing_front_image']??[];$ebi=$_POST['existing_back_image']??[];$efa=$_POST['existing_front_audio']??[];$eba=$_POST['existing_back_audio']??[];$itemIds=[];$n=max(count((array)$front),count((array)$back));
                    for($i=0;$i<$n;$i++){$k=(int)($keys[$i]??$i);$a=trim((string)($front[$i]??''));$b=trim((string)($back[$i]??''));$fid=(int)($ids[$i]??0);$old=null;if($fid){$ck=db()->prepare('SELECT * FROM flashcards WHERE id=? AND quiz_id=?');$ck->execute([$fid,$entityId]);$old=$ck->fetch()?:null;}
                        $fi=trim((string)($efi[$i]??($old['front_image_path']??'')));$bi=trim((string)($ebi[$i]??($old['back_image_path']??'')));$fau=trim((string)($fa[$i]??($efa[$i]??($old['front_audio_path']??''))));$bau=trim((string)($ba[$i]??($eba[$i]??($old['back_audio_path']??''))));$fiu=trim((string)($_POST['front_image_url'][$k]??''));$biu=trim((string)($_POST['back_image_url'][$k]??''));if(preg_match('~^https?://~i',$fiu))$fi=$fiu;if(preg_match('~^https?://~i',$biu))$bi=$biu;
                        if($a===''&&$b===''&&!$fi&&!$bi&&!$fau&&!$bau){if($fid)$itemIds[$i]=$fid;continue;}
                        if($old){db()->prepare('UPDATE flashcards SET front_text=?,back_text=?,front_image_path=?,back_image_path=?,front_audio_path=?,back_audio_path=? WHERE id=? AND quiz_id=?')->execute([$a,$b,$fi?:null,$bi?:null,$fau?:null,$bau?:null,$fid,$entityId]);$itemId=$fid;}
                        else{db()->prepare('INSERT INTO flashcards(course_id,quiz_id,front_text,back_text,front_image_path,back_image_path,front_audio_path,back_audio_path) VALUES(?,?,?,?,?,?,?,?)')->execute([$courseId,$entityId,$a,$b,$fi?:null,$bi?:null,$fau?:null,$bau?:null]);$itemId=(int)db()->lastInsertId();}
                        $itemIds[$i]=$itemId;
                    }
                    $GLOBALS['_qs_builder_item_ids']=$itemIds;$newUrl=url('flashcard-quiz-edit/'.$entityId);
                } elseif($mode==='letters') {
                    $prompts=$_POST['prompt']??[];$answers=$_POST['correct_answer']??[];$ids=$_POST['item_id']??[];$images=$_POST['existing_image']??[];$urls=$_POST['image_url']??[];$itemIds=[];$n=max(count((array)$prompts),count((array)$answers));
                    for($i=0;$i<$n;$i++){$pr=trim((string)($prompts[$i]??''));$ans=trim((string)($answers[$i]??''));$ans=preg_replace('/[\p{Z}\s]+/u',' ',$ans)??$ans;$ans=trim($ans);$lid=(int)($ids[$i]??0);$oldImg=trim((string)($images[$i]??''));$image=$oldImg;$imageUrl=trim((string)($urls[$i]??''));if(preg_match('~^https?://~i',$imageUrl))$image=$imageUrl;
                        if($ans===''){if($lid)$itemIds[$i]=$lid;continue;}$exists=false;if($lid){$ck=db()->prepare('SELECT id FROM letter_builder_items WHERE id=? AND quiz_id=?');$ck->execute([$lid,$entityId]);$exists=(bool)$ck->fetchColumn();}
                        if($exists){db()->prepare('UPDATE letter_builder_items SET prompt=?,correct_answer=?,image_path=?,sort_order=? WHERE id=? AND quiz_id=?')->execute([$pr,$ans,$image?:null,(int)$i,$lid,$entityId]);$itemId=$lid;}else{db()->prepare('INSERT INTO letter_builder_items(quiz_id,prompt,correct_answer,image_path,sort_order) VALUES(?,?,?,?,?)')->execute([$entityId,$pr,$ans,$image?:null,(int)$i]);$itemId=(int)db()->lastInsertId();}$itemIds[$i]=$itemId;
                    }
                    $GLOBALS['_qs_builder_item_ids']=$itemIds;$newUrl=url('letters-quiz-edit/'.$entityId);
                }
            } elseif($mode==='matching') {
                if($entityId){$q=db()->prepare('SELECT * FROM matching_sets WHERE id=?');$q->execute([$entityId]);$set=$q->fetch();if(!$set)throw new RuntimeException('Вправу на зіставлення не знайдено');$courseId=(int)$set['course_id'];}
                if(!$courseId||!can_manage_course($courseId,$u))throw new RuntimeException('Forbidden');
                ensure_interaction_settings_schema();
                $mSettingsJson=!empty($_POST['interaction_settings_present'])?json_encode(qs_extract_interaction_settings_from_post($_POST,'matching'),JSON_UNESCAPED_UNICODE):null;
                if(!$entityId){require_quiz_type_capacity($u,$courseId,'matching');db()->prepare('INSERT INTO matching_sets(course_id,title,description,interaction_settings_json) VALUES(?,?,?,?)')->execute([$courseId,$title,trim((string)($_POST['description']??'')),$mSettingsJson]);$entityId=(int)db()->lastInsertId();}
                else{if($mSettingsJson!==null)db()->prepare('UPDATE matching_sets SET title=?,description=?,interaction_settings_json=? WHERE id=?')->execute([$title,trim((string)($_POST['description']??'')),$mSettingsJson,$entityId]);else db()->prepare('UPDATE matching_sets SET title=?,description=? WHERE id=?')->execute([$title,trim((string)($_POST['description']??'')),$entityId]);}
                $prompts=$_POST['prompt']??[];$answers=$_POST['answer']??[];$ids=$_POST['pair_id']??[];$pu=$_POST['prompt_image_url']??[];$au=$_POST['answer_image_url']??[];$pairIds=[];$n=max(count((array)$prompts),count((array)$answers));
                for($i=0;$i<$n;$i++){$pr=trim((string)($prompts[$i]??''));$an=trim((string)($answers[$i]??''));$pid=(int)($ids[$i]??0);if($pr===''||$an===''){if($pid)$pairIds[$i]=$pid;continue;}$old=null;if($pid){$ck=db()->prepare('SELECT prompt_image_path,answer_image_path FROM matching_pairs WHERE id=? AND set_id=?');$ck->execute([$pid,$entityId]);$old=$ck->fetch()?:null;}
                    $pi=$old['prompt_image_path']??null;$ai=$old['answer_image_path']??null;
                    $promptField='prompt_image_'.$i;$answerField='answer_image_'.$i;
                    $promptUpload=upload_image($promptField);$answerUpload=upload_image($answerField);
                    if(!$promptUpload)$promptUpload=consume_pending_image_upload($promptField);
                    if(!$answerUpload)$answerUpload=consume_pending_image_upload($answerField);
                    $purl=trim((string)($pu[$i]??''));$aurl=trim((string)($au[$i]??''));
                    if($promptUpload)$pi=$promptUpload;elseif(preg_match('~^https?://~i',$purl))$pi=$purl;
                    if($answerUpload)$ai=$answerUpload;elseif(preg_match('~^https?://~i',$aurl))$ai=$aurl;
                    if($old){db()->prepare('UPDATE matching_pairs SET prompt=?,answer=?,prompt_image_path=?,answer_image_path=? WHERE id=? AND set_id=?')->execute([$pr,$an,$pi,$ai,$pid,$entityId]);$pairId=$pid;}else{db()->prepare('INSERT INTO matching_pairs(set_id,prompt,answer,prompt_image_path,answer_image_path) VALUES(?,?,?,?,?)')->execute([$entityId,$pr,$an,$pi,$ai]);$pairId=(int)db()->lastInsertId();}$pairIds[$i]=$pairId;
                }
                $GLOBALS['_qs_builder_pair_ids']=$pairIds;$newUrl=url('matching-edit/'.$entityId);
            } elseif($mode==='roulette') {
                if($entityId){$q=db()->prepare('SELECT * FROM roulette_sets WHERE id=?');$q->execute([$entityId]);$r=$q->fetch();if(!$r)throw new RuntimeException('Рулетка не найдена');$courseId=(int)$r['course_id'];}else{if(!$courseId)throw new RuntimeException('Course missing');if(!can_manage_course($courseId,$u))throw new RuntimeException('Forbidden');db()->prepare('INSERT INTO roulette_sets(course_id,title,description) VALUES(?,?,?)')->execute([$courseId,$title,trim((string)($_POST['description']??''))]);$entityId=(int)db()->lastInsertId();}
                if(!can_manage_course($courseId,$u))throw new RuntimeException('Forbidden');db()->prepare('UPDATE roulette_sets SET title=?,description=? WHERE id=?')->execute([$title,trim((string)($_POST['description']??'')),$entityId]);$labels=$_POST['label']??[];$ids=$_POST['segment_id']??[];$urls=$_POST['segment_image_url']??[];$segmentIds=[];
                foreach((array)$labels as $i=>$lab){$lab=trim((string)$lab);$sid=(int)($ids[$i]??0);if($lab===''){if($sid)$segmentIds[$i]=$sid;continue;}$oldImg=null;if($sid){$ck=db()->prepare('SELECT image_path FROM roulette_segments WHERE id=? AND roulette_id=?');$ck->execute([$sid,$entityId]);$oldImg=$ck->fetchColumn();}$img=$oldImg?:null;$imgUrl=trim((string)($urls[$i]??''));if(preg_match('~^https?://~i',$imgUrl))$img=$imgUrl;$w=max(.01,(float)($_POST['weight'][$i]??1));if($oldImg!==false&&$sid){db()->prepare('UPDATE roulette_segments SET label=?,image_path=?,weight=?,sort_order=? WHERE id=? AND roulette_id=?')->execute([$lab,$img,$w,(int)$i,$sid,$entityId]);$segmentId=$sid;}else{db()->prepare('INSERT INTO roulette_segments(roulette_id,label,image_path,weight,sort_order) VALUES(?,?,?,?,?)')->execute([$entityId,$lab,$img,$w,(int)$i]);$segmentId=(int)db()->lastInsertId();}$segmentIds[$i]=$segmentId;}
                $GLOBALS['_qs_builder_segment_ids']=$segmentIds;$newUrl=url('roulette-edit/'.$entityId);
            } elseif($mode==='pairs') {
                ensure_memory_game_mode_column();ensure_interaction_settings_schema();
                $pSettingsJson=!empty($_POST['interaction_settings_present'])?json_encode(qs_extract_interaction_settings_from_post($_POST,'pairs'),JSON_UNESCAPED_UNICODE):null;
                if($entityId){$q=db()->prepare("SELECT * FROM memory_sets WHERE id=? AND game_mode='pairs'");$q->execute([$entityId]);$set=$q->fetch();if(!$set)throw new RuntimeException('Набор пар не найден');$courseId=(int)$set['course_id'];}
                else{if(!$courseId||!can_manage_course($courseId,$u))throw new RuntimeException('Forbidden');require_quiz_type_capacity($u,$courseId,'pairs');db()->prepare("INSERT INTO memory_sets(course_id,title,card_count,created_by,game_mode,interaction_settings_json) VALUES(?,?,0,?,'pairs',?)")->execute([$courseId,$title,$u['id'],$pSettingsJson]);$entityId=(int)db()->lastInsertId();}
                if(!can_manage_course($courseId,$u))throw new RuntimeException('Forbidden');
                if($pSettingsJson!==null)db()->prepare("UPDATE memory_sets SET title=?,game_mode='pairs',interaction_settings_json=? WHERE id=?")->execute([$title,$pSettingsJson,$entityId]);
                else db()->prepare("UPDATE memory_sets SET title=?,game_mode='pairs' WHERE id=?")->execute([$title,$entityId]);
                save_memory_set_time((int)$entityId);
                $slots=array_values(array_unique(array_filter(array_map('intval',(array)($_POST['card_slot']??[])),fn($x)=>$x>0)));
                foreach($slots as $slot){
                    $text=trim((string)($_POST['card_text'][$slot]??''));
                    $url=trim((string)($_POST['card_image_url'][$slot]??''));$imageField='card_image_'.$slot;$uploaded=upload_image($imageField);
                    if(!$uploaded)$uploaded=consume_pending_image_upload($imageField);
                    $q=db()->prepare('SELECT id,image_path FROM memory_cards WHERE set_id=? AND card_number=?');$q->execute([$entityId,$slot]);$old=$q->fetch()?:null;
                    $image=$uploaded?:($old['image_path']??null);if(!$uploaded&&preg_match('~^https?://~i',$url))$image=$url;
                    if($text===''&&!$image){continue;}
                    if($old){db()->prepare('UPDATE memory_cards SET text_content=?,image_path=?,audio_url=NULL,sort_order=? WHERE id=? AND set_id=?')->execute([$text,$image,$slot,$old['id'],$entityId]);}
                    else{db()->prepare('INSERT INTO memory_cards(set_id,card_number,text_content,image_path,audio_url,sort_order) VALUES(?,?,?,?,NULL,?)')->execute([$entityId,$slot,$text,$image,$slot]);}
                }
                db()->prepare('UPDATE memory_sets SET card_count=(SELECT COUNT(*) FROM memory_cards WHERE set_id=?) WHERE id=?')->execute([$entityId,$entityId]);
                $newUrl=url('pairs-edit/'.$entityId);
            } elseif($mode==='memory') {
                ensure_memory_game_mode_column();
                ensure_memory_card_content_columns();
                ensure_interaction_settings_schema();
                if($entityId){
                    $q=db()->prepare("SELECT * FROM memory_sets WHERE id=? AND game_mode='flip'");
                    $q->execute([$entityId]);$set=$q->fetch();
                    if(!$set)throw new RuntimeException('Набір не знайдено');
                    $courseId=(int)$set['course_id'];
                }else{
                    if(!$courseId||!can_manage_course($courseId,$u))throw new RuntimeException('Forbidden');
                    require_quiz_type_capacity($u,$courseId,'memory');
                    db()->prepare("INSERT INTO memory_sets(course_id,title,card_count,created_by,game_mode,shuffle_cards) VALUES(?,?,0,?,'flip',?)")
                        ->execute([$courseId,$title,$u['id'],!empty($_POST['shuffle_cards'])?1:0]);
                    $entityId=(int)db()->lastInsertId();
                }
                if(!can_manage_course($courseId,$u))throw new RuntimeException('Forbidden');
                db()->prepare("UPDATE memory_sets SET title=?,game_mode='flip',shuffle_cards=? WHERE id=?")
                    ->execute([$title,!empty($_POST['shuffle_cards'])?1:0,$entityId]);
                save_memory_set_time((int)$entityId);
                $slots=array_values(array_unique(array_filter(array_map('intval',(array)($_POST['card_slot']??[])),fn($x)=>$x>0)));
                $cardIds=[];$savedCount=0;
                foreach($slots as $slot){
                    $text=trim((string)($_POST['card_text'][$slot]??''));
                    $questionText=trim((string)($_POST['card_question'][$slot]??''));
                    $postedType=strtolower(trim((string)($_POST['card_type'][$slot]??'info')));
                    $cardType=in_array($postedType,['question','fill','sentence','letters'],true)?$postedType:'info';
                    $taskType=in_array($cardType,['fill','sentence','letters'],true)?$cardType:null;
                    $options=[];$correctIndex=null;$taskJson=null;
                    if($cardType==='question'){
                        $rawOptions=is_array($_POST['card_options'][$slot]??null)?$_POST['card_options'][$slot]:[];
                        $wantedCorrect=(int)($_POST['card_correct'][$slot]??-1);
                        foreach($rawOptions as $rawIndex=>$rawOption){$value=trim((string)$rawOption);if($value==='')continue;if((int)$rawIndex===$wantedCorrect)$correctIndex=count($options);$options[]=$value;}
                        // Autosave must not destroy a previously valid question while it is being edited.
                        if($questionText===''||count($options)<2||count($options)>8||$correctIndex===null)continue;
                    }elseif($taskType!==null){
                        $rawTask=(string)($_POST['card_task_json'][$slot]??'');$decodedTask=json_decode($rawTask,true);
                        if(!is_array($decodedTask)||$questionText==='')continue;
                        $candidateId=(string)($_POST['card_id'][$slot]??'');
                        $normal=live_normalize_closed_cards([['id'=>$candidateId!==''?$candidateId:'memory-'.$entityId.'-'.$slot,'content_type'=>'task','task_type'=>$taskType,'task_payload'=>$decodedTask,'question_text'=>$questionText]]);
                        $taskPayload=$normal[0]['task_payload']??[];
                        if($taskType==='fill'){
                            $sentenceTemplate=trim((string)($taskPayload['sentence_template']??''));
                            $correctAnswer=trim((string)($taskPayload['correct_answer']??''));
                            $taskOptions=(array)($taskPayload['options']??[]);$allowManual=!empty($taskPayload['allow_manual']);
                            if($sentenceTemplate===''||!preg_match('/_{3,}|\{\{blank\}\}/iu',$sentenceTemplate)||$correctAnswer===''||count($taskOptions)>8||(!$allowManual&&(count($taskOptions)<2||!in_array($correctAnswer,$taskOptions,true))))continue;
                        }elseif($taskType==='sentence'){
                            $sentence=trim((string)($taskPayload['sentence']??''));$words=preg_split('/\s+/u',$sentence,-1,PREG_SPLIT_NO_EMPTY)?:[];
                            if(count($words)<2)continue;
                            $tokenWords=array_map(static fn($token)=>(string)($token['text']??''),(array)($taskPayload['tokens']??[]));
                            if($tokenWords!==$words)$taskPayload=live_normalize_closed_cards([['id'=>$candidateId!==''?$candidateId:'memory-'.$entityId.'-'.$slot,'content_type'=>'task','task_type'=>'sentence','task_payload'=>['sentence'=>$sentence,'tokens'=>[]]]])[0]['task_payload'];
                        }else{
                            $correctAnswer=trim((string)($taskPayload['correct_answer']??''));$letters=preg_split('//u',$correctAnswer,-1,PREG_SPLIT_NO_EMPTY)?:str_split($correctAnswer);
                            if(preg_match('/\s/u',$correctAnswer)||count($letters)<2||count($letters)>32)continue;
                            $tileLetters=array_map(static fn($tile)=>(string)($tile['text']??''),(array)($taskPayload['letters']??[]));
                            if($tileLetters!==$letters)$taskPayload=live_normalize_closed_cards([['id'=>$candidateId!==''?$candidateId:'memory-'.$entityId.'-'.$slot,'content_type'=>'task','task_type'=>'letters','task_payload'=>['correct_answer'=>$correctAnswer,'letters'=>[]]]])[0]['task_payload'];
                        }
                        $taskJson=json_encode($taskPayload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
                        if($taskJson===false)continue;
                        $text='';$options=[];$correctIndex=null;
                    }else{
                        $text=$text?:$questionText;
                        if($text==='')continue;
                        $questionText='';
                    }
                    $cardId=(int)($_POST['card_id'][$slot]??0);
                    $oldQ=db()->prepare($cardId>0?'SELECT id,image_path,audio_url FROM memory_cards WHERE set_id=? AND id=? FOR UPDATE':'SELECT id,image_path,audio_url FROM memory_cards WHERE set_id=? AND card_number=? FOR UPDATE');
                    $oldQ->execute([$entityId,$cardId>0?$cardId:$slot]);$old=$oldQ->fetch()?:[];
                    $imageUrl=trim((string)($_POST['card_image_url'][$slot]??''));
                    $image=(!empty($old['image_path'])?(string)$old['image_path']:null);
                    if(filter_var($imageUrl,FILTER_VALIDATE_URL)&&in_array(strtolower((string)parse_url($imageUrl,PHP_URL_SCHEME)),['http','https'],true))$image=$imageUrl;
                    $audio=trim((string)($_POST['card_audio'][$slot]??''));$audio=$audio!==''?$audio:($old['audio_url']??null);
                    $optionsJson=$cardType==='question'?json_encode($options,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES):null;
                    if(!empty($old['id'])){
                        $cid=(int)$old['id'];
                        db()->prepare('UPDATE memory_cards SET card_number=?,text_content=?,question_text=?,image_path=?,audio_url=?,content_type=?,options_json=?,correct_option_index=?,task_type=?,task_json=?,sort_order=? WHERE id=? AND set_id=?')
                            ->execute([$slot,$text,$questionText?:null,$image,$audio,$taskType!==null?'task':$cardType,$optionsJson,$correctIndex,$taskType,$taskJson,$slot,$cid,$entityId]);
                    }else{
                        db()->prepare('INSERT INTO memory_cards(set_id,card_number,text_content,question_text,image_path,audio_url,content_type,options_json,correct_option_index,task_type,task_json,sort_order) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)')
                            ->execute([$entityId,$slot,$text,$questionText?:null,$image,$audio,$taskType!==null?'task':$cardType,$optionsJson,$correctIndex,$taskType,$taskJson,$slot]);
                        $cid=(int)db()->lastInsertId();
                    }
                    $cardIds[$slot]=$cid;$savedCount++;
                }
                db()->prepare('UPDATE memory_sets SET card_count=(SELECT COUNT(*) FROM memory_cards WHERE set_id=?) WHERE id=?')->execute([$entityId,$entityId]);
                $GLOBALS['_qs_builder_memory_card_ids']=$cardIds;
                $newUrl=url('memory-edit/'.$entityId);
            } elseif($mode==='legacy-flashcards') {
                if(!$courseId||!can_manage_course($courseId,$u))throw new RuntimeException('Forbidden');
                $front=$_POST['front']??[];$back=$_POST['back']??[];$ids=$_POST['flashcard_id']??[];$itemIds=[];
                foreach((array)$front as $i=>$f){$f=trim((string)$f);$b=trim((string)($back[$i]??''));$fid=(int)($ids[$i]??0);if($f===''&&$b===''){if($fid)$itemIds[$i]=$fid;continue;}
                    $old=null;if($fid){$ck=db()->prepare('SELECT id FROM flashcards WHERE id=? AND course_id=? AND quiz_id IS NULL');$ck->execute([$fid,$courseId]);$old=(int)$ck->fetchColumn();}
                    if($old){db()->prepare('UPDATE flashcards SET front_text=?,back_text=? WHERE id=?')->execute([$f,$b,$fid]);$itemId=$fid;}
                    else{db()->prepare('INSERT INTO flashcards(course_id,front_text,back_text) VALUES(?,?,?)')->execute([$courseId,$f,$b]);$itemId=(int)db()->lastInsertId();}
                    $itemIds[$i]=$itemId;
                }
                $GLOBALS['_qs_builder_item_ids']=$itemIds;$newUrl=url('flashcards-legacy/'.$courseId);
            } else throw new RuntimeException('Unknown builder mode');
            $autosaveDb->commit();
            $response=['ok'=>true,'saved'=>true,'builder_id'=>$entityId,'course_id'=>$courseId,'redirect_url'=>$newUrl,'saved_at'=>$now];
            foreach(['_qs_builder_item_ids'=>'item_ids','_qs_builder_pair_ids'=>'pair_ids','_qs_builder_segment_ids'=>'segment_ids','_qs_builder_memory_card_ids'=>'card_ids'] as $g=>$key){if(isset($GLOBALS[$g]))$response[$key]=$GLOBALS[$g];}
            echo json_encode($response,JSON_UNESCAPED_UNICODE);exit;
        } catch(Throwable $e){if(isset($autosaveDb)&&$autosaveDb instanceof PDO&&$autosaveDb->inTransaction())$autosaveDb->rollBack();http_response_code(500);echo json_encode(['ok'=>false,'error'=>$e->getMessage()==='Forbidden'?'Forbidden':'Не удалось автосохранить']);exit;}
    }

    /* ---------- Quiz autosave ---------- */
    if ($action==='quiz-autosave') {
        require_role('teacher','admin'); ensure_quiz_answer_image_column();
        if ($_SERVER['REQUEST_METHOD']!=='POST') { http_response_code(405); header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok'=>false,'error'=>'Method not allowed']); exit; }
        check_csrf();
        header('Content-Type: application/json; charset=utf-8');

        $quizId=(int)($_POST['quiz_id']??0);
        $courseId=(int)($_POST['course_id']??0);
        $title=trim($_POST['title']??'');
        $description=trim($_POST['description']??'');

        if ($title==='') { echo json_encode(['ok'=>false,'saved'=>false,'error'=>'Название не заполнено']); exit; }

        if ($quizId) {
            $s=db()->prepare('SELECT * FROM quizzes WHERE id=?');
            $s->execute([$quizId]);
            $existing=$s->fetch();
            if (!$existing) { echo json_encode(['ok'=>false,'error'=>'Квиз не найден']); exit; }
            $courseId=(int)$existing['course_id'];
        } else {
            if (!$courseId || !can_manage_course($courseId,$u)) { echo json_encode(['ok'=>false,'error'=>'Forbidden']); exit; }
        }
        if (!can_manage_course($courseId,$u)) { echo json_encode(['ok'=>false,'error'=>'Forbidden']); exit; }

        try {
            $pdo=db();
            $pdo->beginTransaction();
            if (!$quizId) {
                require_quiz_type_capacity($u,$courseId,'normal');
                $pdo->prepare('INSERT INTO quizzes(course_id,title,description) VALUES(?,?,?)')->execute([$courseId,$title,$description]);
                $quizId=(int)$pdo->lastInsertId();
            } else {
                $pdo->prepare('UPDATE quizzes SET title=?,description=? WHERE id=?')->execute([$title,$description,$quizId]);
            }

            /*
             * Autosave is deliberately tolerant: an unfinished question is not
             * written until it has a question text, at least 2 answers and a
             * selected correct answer. Existing rows keep their stable IDs.
             */
            $savedQuestions=0;
            $savedQuestionIds=[];
            $questionIds=$_POST['question_id']??[];
            $questionTexts=$_POST['question_text']??[];
            $answersAll=$_POST['answers']??[];
            $correctAll=$_POST['correct']??[];
            $imageUrls=$_POST['image_url']??[];
            $answerIdsAll=$_POST['answer_id']??[];
            $answerImageUrls=$_POST['answer_image_url']??[];
            $answerImageClear=$_POST['answer_image_clear']??[];
            $savedAnswerIds=[];

            if (is_array($questionTexts)) {
                foreach ($questionTexts as $i=>$rawText) {
                    $qt=trim((string)$rawText);
                    $answers=is_array($answersAll[$i]??null)?$answersAll[$i]:[];
                    $correct=(string)($correctAll[$i]??'');
                    $validAnswers=[];
                    foreach ($answers as $ai=>$a) {
                        $a=trim((string)$a);
                        if ($a!=='') $validAnswers[(string)$ai]=$a;
                    }
                    $oldId=(int)($questionIds[$i]??0);
                    if ($qt==='' || count($validAnswers)<2 || !array_key_exists($correct,$validAnswers)) {
                        $savedQuestionIds[$i]=$oldId;
                        continue;
                    }

                    $oldImagePath=null;
                    if ($oldId) {
                        $s=$pdo->prepare('SELECT id,image_path FROM questions WHERE id=? AND quiz_id=?');
                        $s->execute([$oldId,$quizId]);
                        $oldRow=$s->fetch();
                    } else $oldRow=false;

                    if ($oldRow) {
                        $questionId=$oldId;
                        $oldImagePath=(string)($oldRow['image_path']??'');
                        $pdo->prepare('UPDATE questions SET question_text=?,sort_order=? WHERE id=? AND quiz_id=?')->execute([$qt,(int)$i,$questionId,$quizId]);
                    } else {
                        $pdo->prepare('INSERT INTO questions(quiz_id,question_text,sort_order) VALUES(?,?,?)')->execute([$quizId,$qt,(int)$i]);
                        $questionId=(int)$pdo->lastInsertId();
                    }

                    // Remote licensed URLs are autosaved; selected local files are uploaded on explicit Save.
                    $remoteImage=trim((string)($imageUrls[$i]??''));
                    if ($remoteImage!=='' && filter_var($remoteImage,FILTER_VALIDATE_URL) && in_array(strtolower((string)parse_url($remoteImage,PHP_URL_SCHEME)),['http','https'],true)) {
                        $pdo->prepare('UPDATE questions SET image_path=? WHERE id=? AND quiz_id=?')->execute([$remoteImage,$questionId,$quizId]);
                    } elseif ($remoteImage!=='' && preg_match('~^public/uploads/(?:[a-f0-9]{32,36})\.(?:jpe?g|png|webp|gif)$~i',$remoteImage)) {
                        $pdo->prepare('UPDATE questions SET image_path=? WHERE id=? AND quiz_id=?')->execute([$remoteImage,$questionId,$quizId]);
                    } elseif ($oldRow && preg_match('~^https?://~i',$oldImagePath) && $remoteImage==='') {
                        $pdo->prepare('UPDATE questions SET image_path=NULL WHERE id=? AND quiz_id=?')->execute([$questionId,$quizId]);
                    }

                    $keptAnswerIds=[];
                    foreach ($validAnswers as $ai=>$a) {
                        $postedAnswerId=(int)($answerIdsAll[$i][$ai]??0);
                        $imageUrl=trim((string)($answerImageUrls[$i][$ai]??''));
                        $clearImage=(string)($answerImageClear[$i][$ai]??'')==='1';
                        $validRemote=$imageUrl!=='' && filter_var($imageUrl,FILTER_VALIDATE_URL) && in_array(strtolower((string)parse_url($imageUrl,PHP_URL_SCHEME)),['http','https'],true);
                        $answerRowId=0;
                        if($postedAnswerId>0){
                            $checkAnswer=$pdo->prepare('SELECT id,image_path FROM quiz_answers WHERE id=? AND question_id=? LIMIT 1');
                            $checkAnswer->execute([$postedAnswerId,$questionId]);
                            $existingAnswerRow=$checkAnswer->fetch();
                            $answerRowId=(int)($existingAnswerRow['id']??0);
                        }
                        if($answerRowId){
                            $pdo->prepare('UPDATE quiz_answers SET answer_text=?,is_correct=? WHERE id=? AND question_id=?')->execute([$a,((string)$ai===$correct)?1:0,$answerRowId,$questionId]);
                            if($clearImage)$pdo->prepare('UPDATE quiz_answers SET image_path=NULL WHERE id=? AND question_id=?')->execute([$answerRowId,$questionId]);
                            elseif($validRemote || preg_match('~^public/uploads/(?:[a-f0-9]{32,36})\.(?:jpe?g|png|webp|gif)$~i',$imageUrl))$pdo->prepare('UPDATE quiz_answers SET image_path=? WHERE id=? AND question_id=?')->execute([$imageUrl,$answerRowId,$questionId]);
                            elseif(preg_match('~^https?://~i',(string)($existingAnswerRow['image_path']??'')) && $imageUrl==='')$pdo->prepare('UPDATE quiz_answers SET image_path=NULL WHERE id=? AND question_id=?')->execute([$answerRowId,$questionId]);
                        }else{
                            $answerImage=$validRemote||preg_match('~^public/uploads/(?:[a-f0-9]{32,36})\.(?:jpe?g|png|webp|gif)$~i',$imageUrl)?$imageUrl:null;
                            $pdo->prepare('INSERT INTO quiz_answers(question_id,answer_text,is_correct,image_path) VALUES(?,?,?,?)')->execute([$questionId,$a,((string)$ai===$correct)?1:0,$answerImage]);
                            $answerRowId=(int)$pdo->lastInsertId();
                        }
                        $keptAnswerIds[]=$answerRowId;
                        $savedAnswerIds[$i][(string)$ai]=$answerRowId;
                    }
                    if($keptAnswerIds){$marks=implode(',',array_fill(0,count($keptAnswerIds),'?'));$pdo->prepare("DELETE FROM quiz_answers WHERE question_id=? AND id NOT IN ($marks)")->execute(array_merge([$questionId],$keptAnswerIds));}
                    $savedQuestionIds[$i]=$questionId;
                    $savedQuestions++;
                }
            }
            $pdo->commit();

            echo json_encode([
                'ok'=>true,
                'saved'=>true,
                'quiz_id'=>$quizId,
                'course_id'=>$courseId,
                'saved_questions'=>$savedQuestions,
                'question_ids'=>$savedQuestionIds,
                'answer_ids'=>$savedAnswerIds,
                'saved_at'=>date('H:i:s')
            ],JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
            http_response_code(500);
            echo json_encode(['ok'=>false,'error'=>'Не удалось выполнить автосохранение']);
        }
        exit;
    }

    if ($action==='quiz-image-upload' && $id && $_SERVER['REQUEST_METHOD']==='POST') {
        require_role('teacher','admin');
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        try {
            if (request_exceeds_post_max_size()) {
                http_response_code(413);
                echo json_encode(['ok'=>false,'error'=>'Запит перевищує post_max_size на хостингу. Зменште зображення або збільште ліміт PHP.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            if (!hash_equals(csrf(), (string)($_POST['csrf'] ?? ''))) {
                http_response_code(419);
                echo json_encode(['ok'=>false,'csrf'=>csrf(),'error'=>'Сесія оновилася. Повторюємо завантаження…'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $quizQuery=db()->prepare('SELECT id,course_id FROM quizzes WHERE id=? LIMIT 1');
            $quizQuery->execute([$id]);
            $imageQuiz=$quizQuery->fetch();
            if(!$imageQuiz || !can_manage_course((int)$imageQuiz['course_id'],$u)) throw new RuntimeException('Немає доступу до цього тесту.');
            $questionId=(int)($_POST['question_id']??0);
            if($questionId<1) throw new RuntimeException('Спочатку збережіть текст питання та щонайменше дві відповіді.');
            $questionQuery=db()->prepare('SELECT id,image_path FROM questions WHERE id=? AND quiz_id=? LIMIT 1');
            $questionQuery->execute([$questionId,$id]);
            $imageQuestion=$questionQuery->fetch();
            if(!$imageQuestion) throw new RuntimeException('Питання ще не збережене. Зачекайте автозбереження та повторіть вибір файлу.');
            $newImagePath=upload_image('image');
            if(!$newImagePath) throw new RuntimeException('Оберіть файл зображення.');
            db()->prepare('UPDATE questions SET image_path=? WHERE id=? AND quiz_id=?')->execute([$newImagePath,$questionId,$id]);
            $oldImagePath=(string)($imageQuestion['image_path']??'');
            if($oldImagePath!=='' && !preg_match('~^https?://~i',$oldImagePath)) delete_file($oldImagePath);
            echo json_encode(['ok'=>true,'path'=>$newImagePath,'url'=>asset_url($newImagePath),'question_id'=>$questionId],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        } catch(Throwable $e) {
            error_log('[QuizSpace quiz image upload '.$id.'] '.$e->__toString());
            http_response_code($e instanceof QuizSpaceUploadException ? 422 : 400);
            echo json_encode(['ok'=>false,'error'=>$e->getMessage()],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        }
        exit;
    }

    if ($action==='quiz-answer-image-upload' && $id && $_SERVER['REQUEST_METHOD']==='POST') {
        require_role('teacher','admin');
        ensure_quiz_answer_image_column();
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        try {
            if (request_exceeds_post_max_size()) {
                http_response_code(413);
                echo json_encode(['ok'=>false,'error'=>'Запит перевищує post_max_size на хостингу. Зменште зображення або збільште ліміт PHP.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            if (!hash_equals(csrf(), (string)($_POST['csrf'] ?? ''))) {
                http_response_code(419);
                echo json_encode(['ok'=>false,'csrf'=>csrf(),'error'=>'Сесія оновилася. Повторюємо завантаження…'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $quizQuery=db()->prepare('SELECT id,course_id FROM quizzes WHERE id=? LIMIT 1');
            $quizQuery->execute([$id]);
            $answerQuiz=$quizQuery->fetch();
            if(!$answerQuiz || !can_manage_course((int)$answerQuiz['course_id'],$u)) throw new RuntimeException('Немає доступу до цього тесту.');
            $questionId=(int)($_POST['question_id']??0);
            $answerId=(int)($_POST['answer_id']??0);
            $check=db()->prepare('SELECT a.id,a.image_path FROM quiz_answers a JOIN questions q ON q.id=a.question_id WHERE a.id=? AND a.question_id=? AND q.quiz_id=? LIMIT 1');
            $check->execute([$answerId,$questionId,$id]);
            $answerRow=$check->fetch();
            if(!$answerRow) throw new RuntimeException('Варіант відповіді ще не збережений. Зачекайте автозбереження та повторіть вибір файлу.');
            $newPath=upload_image('image');
            if(!$newPath) throw new RuntimeException('Оберіть файл зображення.');
            db()->prepare('UPDATE quiz_answers SET image_path=? WHERE id=? AND question_id=?')->execute([$newPath,$answerId,$questionId]);
            $oldPath=(string)($answerRow['image_path']??'');
            if($oldPath!=='' && !preg_match('~^https?://~i',$oldPath)) delete_file($oldPath);
            echo json_encode(['ok'=>true,'path'=>$newPath,'url'=>asset_url($newPath),'question_id'=>$questionId,'answer_id'=>$answerId],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        } catch(Throwable $e) {
            error_log('[QuizSpace quiz answer image upload '.$id.'] '.$e->__toString());
            http_response_code($e instanceof QuizSpaceUploadException ? 422 : 400);
            echo json_encode(['ok'=>false,'error'=>$e->getMessage()],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        }
        exit;
    }

    if ($action==='truefalse-image-upload' && $id && $_SERVER['REQUEST_METHOD']==='POST') {
        require_role('teacher','admin');
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        try {
            if (request_exceeds_post_max_size()) {
                http_response_code(413);
                echo json_encode(['ok'=>false,'error'=>'Запит перевищує post_max_size на хостингу. Зменште зображення або збільште ліміт PHP.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            if (!hash_equals(csrf(), (string)($_POST['csrf'] ?? ''))) {
                http_response_code(419);
                echo json_encode(['ok'=>false,'csrf'=>csrf(),'error'=>'Сесія оновилася. Повторюємо завантаження…'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $quizQuery=db()->prepare("SELECT id,course_id FROM quizzes WHERE id=? AND quiz_type='true_false' LIMIT 1");
            $quizQuery->execute([$id]);
            $imageQuiz=$quizQuery->fetch();
            if(!$imageQuiz || !can_manage_course((int)$imageQuiz['course_id'],$u)) throw new RuntimeException('Квиз True / False не знайдено або немає доступу.');
            $questionId=(int)($_POST['question_id']??0);
            if($questionId<1) throw new RuntimeException('Спочатку заповніть твердження та дочекайтеся автозбереження.');
            $questionQuery=db()->prepare('SELECT id FROM questions WHERE id=? AND quiz_id=? LIMIT 1');
            $questionQuery->execute([$questionId,$id]);
            if(!$questionQuery->fetchColumn()) throw new RuntimeException('Твердження ще не збережене. Повторіть вибір після автозбереження.');
            $newImagePath=upload_image('image');
            if(!$newImagePath) throw new QuizSpaceUploadException('Оберіть файл зображення.');
            db()->prepare('UPDATE questions SET image_path=? WHERE id=? AND quiz_id=?')->execute([$newImagePath,$questionId,$id]);
            echo json_encode(['ok'=>true,'path'=>$newImagePath,'url'=>asset_url($newImagePath),'question_id'=>$questionId],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        } catch(Throwable $e) {
            error_log('[QuizSpace TrueFalse image upload '.$id.'] '.$e->__toString());
            http_response_code($e instanceof QuizSpaceUploadException ? 422 : 400);
            echo json_encode(['ok'=>false,'error'=>$e->getMessage()],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        }
        exit;
    }

    if ($action==='quiz-create' || $action==='quiz-edit') {
        require_role('teacher','admin'); ensure_quiz_answer_image_column(); $quiz=null;$courseId=$id;
        if($action==='quiz-edit'){ $s=db()->prepare('SELECT * FROM quizzes WHERE id=?');$s->execute([$id]);$quiz=$s->fetch();if(!$quiz)exit('Тест не найден');$courseId=(int)$quiz['course_id'];}
        if(!can_manage_course($courseId,$u))exit('Forbidden');
        if($_SERVER['REQUEST_METHOD']==='POST'){
            check_csrf();
            $title=trim((string)($_POST['title']??''));
            $description=trim((string)($_POST['description']??''));
            if($title===''){flash('Введите название теста.');redirect($action==='quiz-edit'?'quiz-edit/'.$id:'quiz-create/'.$courseId);}

            $questionIds=is_array($_POST['question_id']??null)?$_POST['question_id']:[];
            $questionTexts=is_array($_POST['question_text']??null)?$_POST['question_text']:[];
            $answersAll=is_array($_POST['answers']??null)?$_POST['answers']:[];
            $correctAll=is_array($_POST['correct']??null)?$_POST['correct']:[];
            $uploadedFiles=[];
            $filesToDelete=[];
            $pdo=db();
            try {
                $pdo->beginTransaction();
                if($quiz){
                    $pdo->prepare('UPDATE quizzes SET title=?,description=? WHERE id=?')->execute([$title,$description,$id]);
                    $qid=(int)$id;
                } else {
                    require_quiz_type_capacity($u,$courseId,'normal');
                    $pdo->prepare("INSERT INTO quizzes(course_id,title,description,quiz_type) VALUES(?,?,?,'normal')")->execute([$courseId,$title,$description]);
                    $qid=(int)$pdo->lastInsertId();
                }

                $keepQuestions=[];
                foreach($questionTexts as $i=>$rawText){
                    $questionText=trim((string)$rawText);
                    if($questionText==='')continue;
                    $postedQuestionId=(int)($questionIds[$i]??0);
                    $oldQuestion=null;
                    if($postedQuestionId>0){
                        $check=$pdo->prepare('SELECT id,image_path FROM questions WHERE id=? AND quiz_id=? LIMIT 1');
                        $check->execute([$postedQuestionId,$qid]);
                        $oldQuestion=$check->fetch()?:null;
                    }
                    if($oldQuestion){
                        $questionId=(int)$oldQuestion['id'];
                        $pdo->prepare('UPDATE questions SET question_text=?,sort_order=? WHERE id=? AND quiz_id=?')->execute([$questionText,(int)$i,$questionId,$qid]);
                    }else{
                        $pdo->prepare('INSERT INTO questions(quiz_id,question_text,sort_order) VALUES(?,?,?)')->execute([$qid,$questionText,(int)$i]);
                        $questionId=(int)$pdo->lastInsertId();
                    }

                    $oldQuestionImage=(string)($oldQuestion['image_path']??'');
                    $newQuestionImage=upload_image('question_image_'.$i);
                    if($newQuestionImage)$uploadedFiles[]=$newQuestionImage;
                    $remoteImage=trim((string)($_POST['image_url'][$i]??''));
                    $validRemote=$remoteImage!=='' && filter_var($remoteImage,FILTER_VALIDATE_URL) && in_array(strtolower((string)parse_url($remoteImage,PHP_URL_SCHEME)),['http','https'],true);
                    if(!$newQuestionImage && $validRemote)$newQuestionImage=$remoteImage;
                    if($newQuestionImage!==null && $newQuestionImage!=='' && $newQuestionImage!==$oldQuestionImage){
                        $pdo->prepare('UPDATE questions SET image_path=? WHERE id=? AND quiz_id=?')->execute([$newQuestionImage,$questionId,$qid]);
                        if($oldQuestionImage!=='')$filesToDelete[]=$oldQuestionImage;
                    }

                    $answerRows=is_array($answersAll[$i]??null)?$answersAll[$i]:[];
                    $correctIndex=(string)($correctAll[$i]??'');
                    $keptAnswerIds=[];$validAnswerCount=0;$correctCount=0;
                    foreach($answerRows as $answerIndex=>$rawAnswer){
                        $answerText=trim((string)$rawAnswer);
                        if($answerText==='')continue;
                        $validAnswerCount++;
                        $isCorrect=((string)$answerIndex===$correctIndex)?1:0;
                        if($isCorrect)$correctCount++;
                        $postedAnswerId=(int)($_POST['answer_id'][$i][$answerIndex]??0);
                        $oldAnswer=null;
                        if($postedAnswerId>0){
                            $check=$pdo->prepare('SELECT id,image_path FROM quiz_answers WHERE id=? AND question_id=? LIMIT 1');
                            $check->execute([$postedAnswerId,$questionId]);
                            $oldAnswer=$check->fetch()?:null;
                        }
                        $oldAnswerImage=(string)($oldAnswer['image_path']??'');
                        $answerImage=$oldAnswerImage;
                        $uploadedAnswer=upload_image('answer_image_'.$i.'_'.$answerIndex);
                        if($uploadedAnswer){$uploadedFiles[]=$uploadedAnswer;$answerImage=$uploadedAnswer;}
                        $clearImage=(string)($_POST['answer_image_clear'][$i][$answerIndex]??'')==='1';
                        if($clearImage)$answerImage='';
                        $answerRemote=trim((string)($_POST['answer_image_url'][$i][$answerIndex]??''));
                        if($answerRemote!=='' && filter_var($answerRemote,FILTER_VALIDATE_URL) && in_array(strtolower((string)parse_url($answerRemote,PHP_URL_SCHEME)),['http','https'],true))$answerImage=$answerRemote;
                        if($oldAnswer){
                            $answerId=(int)$oldAnswer['id'];
                            $pdo->prepare('UPDATE quiz_answers SET answer_text=?,is_correct=?,image_path=? WHERE id=? AND question_id=?')->execute([$answerText,$isCorrect,$answerImage!==''?$answerImage:null,$answerId,$questionId]);
                            if($oldAnswerImage!=='' && $oldAnswerImage!==$answerImage)$filesToDelete[]=$oldAnswerImage;
                        }else{
                            $pdo->prepare('INSERT INTO quiz_answers(question_id,answer_text,is_correct,image_path) VALUES(?,?,?,?)')->execute([$questionId,$answerText,$isCorrect,$answerImage!==''?$answerImage:null]);
                            $answerId=(int)$pdo->lastInsertId();
                        }
                        $keptAnswerIds[]=$answerId;
                    }
                    if($validAnswerCount<2)throw new RuntimeException('У каждого вопроса должно быть минимум 2 заполненные варианты ответа.');
                    if($correctCount!==1)throw new RuntimeException('Для каждого вопроса выберите ровно один правильный вариант ответа.');
                    if($keptAnswerIds){
                        $marks=implode(',',array_fill(0,count($keptAnswerIds),'?'));
                        $oldImages=$pdo->prepare("SELECT image_path FROM quiz_answers WHERE question_id=? AND id NOT IN ($marks)");
                        $oldImages->execute(array_merge([$questionId],$keptAnswerIds));
                        foreach($oldImages->fetchAll(PDO::FETCH_COLUMN) as $path)if($path)$filesToDelete[]=(string)$path;
                        $pdo->prepare("DELETE FROM quiz_answers WHERE question_id=? AND id NOT IN ($marks)")->execute(array_merge([$questionId],$keptAnswerIds));
                    }
                    $keepQuestions[]=$questionId;
                }
                if(!$keepQuestions)throw new RuntimeException('Додайте хоча б одне заповнене питання.');
                if($quiz){
                    $marks=implode(',',array_fill(0,count($keepQuestions),'?'));
                    $oldRows=$pdo->prepare("SELECT q.image_path,qa.image_path answer_image FROM questions q LEFT JOIN quiz_answers qa ON qa.question_id=q.id WHERE q.quiz_id=? AND q.id NOT IN ($marks)");
                    $oldRows->execute(array_merge([$qid],$keepQuestions));
                    foreach($oldRows->fetchAll() as $oldRow){if(!empty($oldRow['image_path']))$filesToDelete[]=(string)$oldRow['image_path'];if(!empty($oldRow['answer_image']))$filesToDelete[]=(string)$oldRow['answer_image'];}
                    $pdo->prepare("DELETE qa FROM quiz_answers qa JOIN questions q ON q.id=qa.question_id WHERE q.quiz_id=? AND q.id NOT IN ($marks)")->execute(array_merge([$qid],$keepQuestions));
                    $pdo->prepare("DELETE FROM questions WHERE quiz_id=? AND id NOT IN ($marks)")->execute(array_merge([$qid],$keepQuestions));
                }
                // Question identity is its database ID. Equal prompt text is allowed and must not delete other questions.
                $pdo->commit();
                foreach(array_unique($filesToDelete) as $path)delete_file($path);
                flash('Тест сохранён.');redirect('course/'.$courseId);
            } catch(Throwable $e){
                if($pdo->inTransaction())$pdo->rollBack();
                foreach(array_unique($uploadedFiles) as $path)delete_file($path);
                quizspace_log_failure('normal-quiz-save', $e, ['stage'=>'quiz_question_answer_transaction', 'task_id'=>$quiz['id']??$courseId]);
                flash('Не вдалося зберегти тест: '.$e->getMessage());
                redirect($quiz?'quiz-edit/'.$id:'quiz-create/'.$courseId);
            }
        }
        $questions=[];
        if($quiz){$s=db()->prepare('SELECT * FROM questions WHERE quiz_id=? ORDER BY sort_order,id');$s->execute([$quiz['id']]);$questions=$s->fetchAll();foreach($questions as &$q){$a=db()->prepare('SELECT * FROM quiz_answers WHERE question_id=? ORDER BY id');$a->execute([$q['id']]);$q['answers']=$a->fetchAll();}}
        view('quiz/form',['quiz'=>$quiz,'questions'=>$questions,'courseId'=>$courseId,'me'=>$u]);exit;
    }

    if($action==='quiz-play'&&$id){
        ensure_quiz_answer_image_column();
        $s=db()->prepare('SELECT q.*,qu.course_id,qu.title,qu.quiz_type FROM quizzes qu JOIN questions q ON q.quiz_id=qu.id WHERE qu.id=? ORDER BY q.sort_order,q.id');$s->execute([$id]);$rawQuestions=$s->fetchAll();
        // Each database row is a separate question, even when two prompts have identical text.
        // Stable question IDs keep their answer sets and saved results independent.
        $questions=[];
        foreach($rawQuestions as $row){
            if(trim((string)$row['question_text'])==='')continue;
            $a=db()->prepare('SELECT * FROM quiz_answers WHERE question_id=? ORDER BY RAND()');$a->execute([$row['id']]);
            $answers=[];$seenOptions=[];$hasCorrect=false;
            foreach($a->fetchAll() as $answerRow){
                $answerKey=quiz_text_key((string)$answerRow['answer_text']);
                if($answerKey===''||isset($seenOptions[$answerKey]))continue;
                $seenOptions[$answerKey]=true;$answers[]=$answerRow;
                if((int)$answerRow['is_correct']===1)$hasCorrect=true;
            }
            if(!$hasCorrect)continue;
            $row['answers']=$answers;$questions[]=$row;
        }
        if(!$questions)exit('Тест пуст');shuffle($questions);$courseId=(int)$questions[0]['course_id'];if(!can_access_course($courseId,$u))exit('Forbidden');if(!assignment_allows($id,'quiz',$u))exit('Это задание назначено другому ученику.');
        if($_SERVER['REQUEST_METHOD']==='POST'){
            check_csrf();$score=0;$pdo=db();$pdo->beginTransaction();
            try{
                $attempt=$pdo->prepare('INSERT INTO attempts(student_id,course_id,type,material_id,total) VALUES(?,?,?,?,?)');
                $attempt->execute([$u['id'],$courseId,'quiz',$id,count($questions)]);$aid=(int)$pdo->lastInsertId();
                $insertResult=$pdo->prepare('INSERT INTO result_answers(attempt_id,question_id,prompt,given_answer,correct_answer,is_correct) VALUES(?,?,?,?,?,?)');
                foreach($questions as $q){
                    $given=(string)($_POST['q'][$q['id']]??'');$correct='';
                    foreach($q['answers'] as $a)if((int)$a['is_correct']){$correct=(string)$a['answer_text'];break;}
                    $ok=hash_equals($correct,$given);if($ok)$score++;
                    $insertResult->execute([$aid,$q['id'],$q['question_text'],$given,$correct,$ok?1:0]);
                }
                $pdo->prepare('UPDATE attempts SET score=? WHERE id=?')->execute([$score,$aid]);
                $pdo->commit();redirect('attempt-result/'.$aid);
            }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('[QuizSpace quiz attempt save] '.$e->__toString());throw $e;}
        }
        view('quiz/play',['quizTitle'=>$questions[0]['title'],'questions'=>$questions,'me'=>$u]);exit;
    }


    /* ---------- QA quiz autosave ---------- */
    if ($action==='qa-quiz-autosave') {
        require_role('teacher','admin');
        if ($_SERVER['REQUEST_METHOD']!=='POST') { http_response_code(405); header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok'=>false,'error'=>'Method not allowed']); exit; }
        check_csrf(); header('Content-Type: application/json; charset=utf-8');
        ensure_qa_question_limit_column();
        $quizId=(int)($_POST['quiz_id']??0); $courseId=(int)($_POST['course_id']??0); $title=trim($_POST['title']??'');
        $optionCount=max(2,min(4,(int)($_POST['option_count']??4)));
        $questionLimit=max(0,min(100,(int)($_POST['question_limit']??0)));
        if($title===''){echo json_encode(['ok'=>false,'error'=>'Название не заполнено']);exit;}
        if($quizId){$s=db()->prepare("SELECT * FROM quizzes WHERE id=? AND quiz_type='qa'");$s->execute([$quizId]);$existing=$s->fetch();if(!$existing){echo json_encode(['ok'=>false,'error'=>'Квиз не найден']);exit;}$courseId=(int)$existing['course_id'];}
        if(!$courseId||!can_manage_course($courseId,$u)){echo json_encode(['ok'=>false,'error'=>'Forbidden']);exit;}
        try{
            db()->beginTransaction();
            if(!$quizId){require_quiz_type_capacity($u,$courseId,'qa');db()->prepare("INSERT INTO quizzes(course_id,title,description,quiz_type,qa_option_count,qa_question_limit) VALUES(?,?,?,?,?,?)")->execute([$courseId,$title,'Питання → Відповідь','qa',$optionCount,$questionLimit]);$quizId=(int)db()->lastInsertId();}
            else db()->prepare("UPDATE quizzes SET title=?,qa_option_count=?,qa_question_limit=? WHERE id=? AND quiz_type='qa'")->execute([$title,$optionCount,$questionLimit,$quizId]);

            $ids=$_POST['item_id']??[];$qs=$_POST['question_text']??[];$ans=$_POST['correct_answer']??[];
            foreach(['ids','qs','ans'] as $x)if(!is_array($$x))$$x=[$$x];
            $keep=[];$savedIds=[];$replacedImages=[];$n=max(count($qs),count($ans),count($ids));
            for($i=0;$i<$n;$i++){
                $q=trim((string)($qs[$i]??''));$a=trim((string)($ans[$i]??''));$bi=(int)($ids[$i]??0);
                $exists=false;
                $oldImage='';
                if($bi>0){$st=db()->prepare('SELECT id,image_path FROM bank_questions WHERE id=? AND quiz_id=?');$st->execute([$bi,$quizId]);$existingRow=$st->fetch();$exists=(bool)$existingRow;$oldImage=trim((string)($existingRow['image_path']??''));}
                if($q!==''&&$a!==''){
                    // Pre-uploaded image token (or plain file) for this row; null keeps the stored image.
                    $newImage=upload_image('qa_image_'.$i);
                    if($exists){db()->prepare('UPDATE bank_questions SET question_text=?,correct_answer=?,image_path=COALESCE(?,image_path) WHERE id=? AND quiz_id=?')->execute([$q,$a,$newImage,$bi,$quizId]);if($newImage&&$oldImage!=='')$replacedImages[]=$oldImage;}
                    else{db()->prepare('INSERT INTO bank_questions(course_id,quiz_id,question_text,correct_answer,topic,image_path) VALUES(?,?,?,?,?,?)')->execute([$courseId,$quizId,$q,$a,'',$newImage]);$bi=(int)db()->lastInsertId();}
                    $keep[]=$bi;$savedIds[]=$bi;
                }elseif($exists){
                    // An existing row that is temporarily incomplete while the teacher edits
                    // it stays in the database and keeps its ID until the row is completed.
                    $keep[]=$bi;$savedIds[]=$bi;
                }else{
                    $savedIds[]=0;
                }
            }
            // Consolidate old duplicate prompts before deleting rows; old result references are remapped.
            // Preserve all bank_question rows: identical prompt text does not mean identical question IDs.
            // Removed questions are unlinked from history snapshots before their source rows are deleted.
            $removedImages=collect_unkept_image_paths('bank_questions','quiz_id',$quizId,$keep);
            remove_qa_questions_not_kept($quizId, $keep);
            db()->commit();
            // Files go only after the commit: delete_file() refuses to unlink inside an open transaction.
            foreach(array_merge($replacedImages,$removedImages) as $oldPath) delete_file($oldPath);
            echo json_encode(['ok'=>true,'quiz_id'=>$quizId,'course_id'=>$courseId,'item_ids'=>$savedIds,'saved_at'=>date('H:i:s')],JSON_UNESCAPED_UNICODE);
        }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();$uploadFailed=$e instanceof QuizSpaceUploadException;http_response_code($uploadFailed?422:500);echo json_encode(['ok'=>false,'error'=>$uploadFailed?$e->getMessage():'Не удалось выполнить автосохранение']);}
        exit;
    }

    /* ---------- QA quiz: named Question → Answer quiz ---------- */
    if($action==='qa-quiz-create'&&$id){
        require_role('teacher','admin');ensure_qa_question_limit_column();$courseId=$id;if(!can_manage_course($courseId,$u))exit('Forbidden');
        if($_SERVER['REQUEST_METHOD']==='POST'){
            check_csrf();$title=trim($_POST['title']??'');$optionCount=max(2,min(4,(int)($_POST['option_count']??4)));$questionLimit=max(0,min(100,(int)($_POST['question_limit']??0)));$qs=$_POST['question_text']??[];$ans=$_POST['correct_answer']??[];
            if(!is_array($qs))$qs=[$qs];if(!is_array($ans))$ans=[$ans];
            if($title===''){flash('Введите название квиза.');redirect('qa-quiz-create/'.$courseId);}
            $valid=[];$n=max(count($qs),count($ans));
            for($i=0;$i<$n;$i++){ $q=trim((string)($qs[$i]??''));$a=trim((string)($ans[$i]??''));if($q!==''&&$a!=='')$valid[]=[$q,$a,$i]; }
            if(count($valid)<2){flash('Добавьте минимум 2 вопроса, чтобы приложение могло подмешать ответы.');redirect('qa-quiz-create/'.$courseId);}
            db()->beginTransaction();
            try{
                require_quiz_type_capacity($u,$courseId,'qa');
                db()->prepare("INSERT INTO quizzes(course_id,title,description,quiz_type,qa_option_count,qa_question_limit) VALUES(?,?,?,?,?,?)")->execute([$courseId,$title,'Питання → Відповідь','qa',$optionCount,$questionLimit]);
                $qid=(int)db()->lastInsertId();
                foreach($valid as $i=>$r) db()->prepare('INSERT INTO bank_questions(course_id,quiz_id,question_text,correct_answer,topic,image_path) VALUES(?,?,?,?,?,?)')->execute([$courseId,$qid,$r[0],$r[1],'',upload_image('qa_image_'.$r[2])]);
                db()->commit();flash('Квиз Питання → Відповідь создан.');redirect('course/'.$courseId);
            }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
        }
        view('special/qa-quiz-edit',['quiz'=>['course_id'=>$courseId,'title'=>'','qa_question_limit'=>0,'qa_option_count'=>4],'items'=>[],'courseId'=>$courseId,'createMode'=>true,'me'=>$u]);exit;
    }
    if($action==='qa-quiz-edit'&&$id){
        require_role('teacher','admin');ensure_qa_question_limit_column();$s=db()->prepare("SELECT * FROM quizzes WHERE id=? AND quiz_type='qa'");$s->execute([$id]);$quiz=$s->fetch();if(!$quiz)exit('Квиз не найден');
        if(!can_manage_course((int)$quiz['course_id'],$u))exit('Forbidden');
        if($_SERVER['REQUEST_METHOD']==='POST'){
            check_csrf();$title=trim($_POST['title']??'');$optionCount=max(2,min(4,(int)($_POST['option_count']??($quiz['qa_option_count']??4))));$questionLimit=max(0,min(100,(int)($_POST['question_limit']??($quiz['qa_question_limit']??0))));$qs=$_POST['question_text']??[];$ans=$_POST['correct_answer']??[];$ids=$_POST['item_id']??[];
            foreach(['qs','ans','ids'] as $x)if(!is_array($$x))$$x=[$$x];
            if($title===''){flash('Введите название квиза.');redirect('qa-quiz-edit/'.$id);}
            $keep=[];$replacedImages=[];db()->beginTransaction();
            try{
                db()->prepare('UPDATE quizzes SET title=?,qa_option_count=?,qa_question_limit=? WHERE id=?')->execute([$title,$optionCount,$questionLimit,$id]);
                $n=max(count($qs),count($ans));
                for($i=0;$i<$n;$i++){
                    $q=trim((string)($qs[$i]??''));$a=trim((string)($ans[$i]??''));if($q===''||$a==='')continue;
                    $bi=(int)($ids[$i]??0);
                    $newImage=upload_image('qa_image_'.$i);
                    $oldImage='';
                    if($bi>0){$cur=db()->prepare('SELECT image_path FROM bank_questions WHERE id=? AND quiz_id=?');$cur->execute([$bi,$id]);$oldImage=trim((string)($cur->fetchColumn()?:''));}
                    if($bi>0){db()->prepare('UPDATE bank_questions SET question_text=?,correct_answer=?,image_path=COALESCE(?,image_path) WHERE id=? AND quiz_id=?')->execute([$q,$a,$newImage,$bi,$id]);if($newImage&&$oldImage!=='')$replacedImages[]=$oldImage;}
                    else{db()->prepare('INSERT INTO bank_questions(course_id,quiz_id,question_text,correct_answer,topic,image_path) VALUES(?,?,?,?,?,?)')->execute([$quiz['course_id'],$id,$q,$a,'',$newImage]);$bi=(int)db()->lastInsertId();}
                    $keep[]=$bi;
                }
                // Remove only rows omitted from the editor snapshot; equal prompt text never merges distinct question IDs.
                $removedImages=collect_unkept_image_paths('bank_questions','quiz_id',$id,$keep);
                remove_qa_questions_not_kept($id, $keep);
                db()->commit();
                foreach(array_merge($replacedImages,$removedImages) as $oldPath) delete_file($oldPath);
                flash('Квиз обновлён.');redirect('course/'.$quiz['course_id']);
            }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
        }
        $s=db()->prepare('SELECT * FROM bank_questions WHERE quiz_id=? ORDER BY id');$s->execute([$id]);
        // Render every saved question row; database IDs, not prompt strings, define identity.
        $items=$s->fetchAll();
        view('special/qa-quiz-edit',['quiz'=>$quiz,'items'=>$items,'courseId'=>(int)$quiz['course_id'],'createMode'=>false,'me'=>$u]);exit;
    }
    if($action==='qa-quiz-play'&&$id){
        ensure_qa_question_limit_column();
        $s=db()->prepare("SELECT q.*,c.title course_title FROM quizzes q JOIN courses c ON c.id=q.course_id WHERE q.id=? AND q.quiz_type='qa'");$s->execute([$id]);$quiz=$s->fetch();if(!$quiz)exit('Квиз не найден');
        if(!can_access_course((int)$quiz['course_id'],$u)||!assignment_allows($id,'quiz',$u))exit('Forbidden');
        $s=db()->prepare("SELECT * FROM bank_questions WHERE quiz_id=? AND TRIM(question_text)<>'' AND TRIM(correct_answer)<>'' ORDER BY id");$s->execute([$id]);
        // Repeated prompt text is permitted. Keep each bank_questions row independently.
        $pool=$s->fetchAll();
        if(!$pool)exit('В этом квизе пока нет сохранённых вопросов и ответов.');

        // Build distractors from the complete question pool, even when only a random subset is asked this attempt.
        $answerPool=[];$answerKeys=[];
        foreach($pool as $row){$answer=trim((string)$row['correct_answer']);$key=quiz_text_key($answer);if($answer!==''&&!isset($answerKeys[$key])){$answerKeys[$key]=true;$answerPool[]=$answer;}}
        $limit=max(0,min(100,(int)($quiz['qa_question_limit']??0)));
        $expectedCount=$limit>0?min($limit,count($pool)):count($pool);
        if($_SERVER['REQUEST_METHOD']==='POST'){
            check_csrf();
            $postedIds=json_decode((string)($_POST['qa_question_ids']??'[]'),true);
            if(!is_array($postedIds))$postedIds=[];
            $byId=[];foreach($pool as $row)$byId[(int)$row['id']]=$row;
            $selected=[];$seenIds=[];
            foreach($postedIds as $postedId){$postedId=(int)$postedId;if(isset($byId[$postedId])&&!isset($seenIds[$postedId])){$selected[]=$byId[$postedId];$seenIds[$postedId]=true;}}
            if(count($selected)!==$expectedCount){http_response_code(400);exit('Список вопросов попытки повреждён. Обновите страницу и начните заново.');}
            $items=$selected;
        }else{
            $items=$pool;shuffle($items);if($expectedCount<count($items))$items=array_slice($items,0,$expectedCount);
        }

        $wanted=max(2,min(4,(int)($quiz['qa_option_count']??4)));
        foreach($items as &$it){
            $correct=trim((string)$it['correct_answer']);
            $correctKey=quiz_text_key($correct);
            $others=array_values(array_filter($answerPool,fn($a)=>quiz_text_key((string)$a)!==$correctKey));
            shuffle($others);
            $opts=array_merge([$correct],array_slice($others,0,$wanted-1));
            shuffle($opts);$it['options']=$opts;
        }
        unset($it);
        if($_SERVER['REQUEST_METHOD']==='POST'){
            $submitted=$_POST['qa']??[];if(!is_array($submitted))$submitted=[];
            $pdo=db();
            try{
                $pdo->beginTransaction();
                $attempt=$pdo->prepare('INSERT INTO attempts(student_id,course_id,type,material_id,total) VALUES(?,?,?,?,?)');
                $attempt->execute([$u['id'],(int)$quiz['course_id'],'qa',$id,count($items)]);$aid=(int)$pdo->lastInsertId();$score=0;
                $ins=$pdo->prepare('INSERT INTO result_answers(attempt_id,bank_question_id,prompt,given_answer,correct_answer,is_correct) VALUES(?,?,?,?,?,?)');
                foreach($items as $it){$given=(string)($submitted[$it['id']]??'');$correct=(string)$it['correct_answer'];$ok=quiz_text_key($given)===quiz_text_key($correct);if($ok)$score++;$ins->execute([$aid,$it['id'],$it['question_text'],$given,$correct,$ok?1:0]);}
                $pdo->prepare('UPDATE attempts SET score=? WHERE id=?')->execute([$score,$aid]);
                $pdo->commit();redirect('attempt-result/'.$aid);
            }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();quizspace_log_failure('qa-attempt-save',$e,['stage'=>'qa_attempt_transaction','task_id'=>$id]);throw $e;}
        }
        $questionIds=array_map(static fn($row)=>(int)$row['id'],$items);
        view('special/qa-quiz-play',['quiz'=>$quiz,'items'=>$items,'questionIds'=>$questionIds,'me'=>$u]);exit;
    }

    /* ---------- Reusable arcade templates for existing quizzes ---------- */
    if($action==='arcade-library'&&$id){
        $courseId=(int)$id;
        if(!can_access_course($courseId,$u))exit('Forbidden');
        $courseQ=db()->prepare('SELECT id,title FROM courses WHERE id=?');$courseQ->execute([$courseId]);$course=$courseQ->fetch();if(!$course)exit('Курс не найден');
        $sourceQuizzes=arcade_source_catalog($courseId);
        if(($u['role']??'')==='student')$sourceQuizzes=array_values(array_filter($sourceQuizzes,static fn($q)=>assignment_allows((int)$q['id'],arcade_assignment_type($q['quiz_type']),$u)));
        view('arcade/library',['course'=>$course,'courseId'=>$courseId,'templates'=>arcade_template_catalog(),'sourceQuizzes'=>$sourceQuizzes,'me'=>$u]);exit;
    }
    if($action==='arcade-start'&&$id&&$_SERVER['REQUEST_METHOD']==='POST'){
        $u=require_role('teacher','admin');check_csrf();ensure_arcade_match_schema();
        $courseId=(int)$id;$quizId=(int)($_POST['quiz_id']??0);$templateKey=(string)($_POST['template']??'');$templates=arcade_template_catalog();
        // The library posts "type:id"; a bare quiz_id is still accepted and resolved from quizzes.quiz_type.
        $sourceType='';
        if(preg_match('/^([a-z_]+):(\d+)$/',(string)($_POST['source']??''),$sourceMatch)){$sourceType=$sourceMatch[1];$quizId=(int)$sourceMatch[2];}
        else{$typeQ=db()->prepare("SELECT COALESCE(quiz_type,'normal') FROM quizzes WHERE id=? AND course_id=?");$typeQ->execute([$quizId,$courseId]);$sourceType=(string)($typeQ->fetchColumn()?:'');}
        if(!can_manage_course($courseId,$u)||!isset($templates[$templateKey])){http_response_code(403);exit('Forbidden');}
        $sourceQuiz=arcade_load_source($courseId,$sourceType,$quizId);
        if(!$sourceQuiz||!assignment_allows($quizId,arcade_assignment_type($sourceType),$u)){flash('Этот квиз недоступен для вашей учётной записи.');redirect('arcade-library/'.$courseId);}
        $snapshot=arcade_build_question_snapshot($sourceQuiz,$templateKey);
        if(count($snapshot)<1){flash('В выбранном квизе нет вопросов с правильными ответами.');redirect('arcade-library/'.$courseId);}
        $pdo=db();$pdo->beginTransaction();
        try{
            $codeAlphabet='ABCDEFGHJKLMNPQRSTUVWXYZ23456789';$matchCode='';$matchId=0;
            for($try=0;$try<8;$try++){
                $matchCode='';for($i=0;$i<6;$i++)$matchCode.=$codeAlphabet[random_int(0,strlen($codeAlphabet)-1)];
                try{
                    $ins=$pdo->prepare("INSERT INTO arcade_matches(match_code,course_id,quiz_id,template_key,quiz_type,created_by,status,questions_json,current_index) VALUES(?,?,?,?,?,?,'waiting',?,0)");
                    $ins->execute([$matchCode,$courseId,$quizId,$templateKey,(string)($sourceQuiz['quiz_type']??'normal'),(int)$u['id'],json_encode($snapshot,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);
                    $matchId=(int)$pdo->lastInsertId();break;
                }catch(PDOException $e){if((string)$e->getCode()!=='23000'||$try===7)throw $e;}
            }
            $pdo->commit();
            // Only the teacher creates and launches the room. Students join using the room PIN/QR.
            redirect('arcade-match/'.$matchId);
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    if($action==='arcade-launch'&&$id&&$_SERVER['REQUEST_METHOD']==='POST'){
        $u=require_role('teacher','admin');check_csrf();ensure_arcade_match_schema();
        $q=db()->prepare('SELECT * FROM arcade_matches WHERE id=?');$q->execute([(int)$id]);$match=$q->fetch();
        if(!$match){http_response_code(404);exit('Матч не знайдено.');}
        if(!can_manage_course((int)$match['course_id'],$u) && (int)$match['created_by']!==(int)$u['id']){http_response_code(403);exit('Forbidden');}
        $pdo=db();$pdo->beginTransaction();
        try{
            $lock=$pdo->prepare('SELECT * FROM arcade_matches WHERE id=? FOR UPDATE');$lock->execute([(int)$id]);$locked=$lock->fetch();
            if(!$locked || ($locked['status']??'')!=='waiting') throw new RuntimeException('Эта игровая комната уже запущена или завершена.');
            $countQ=$pdo->prepare('SELECT COUNT(*) FROM arcade_match_players WHERE match_id=?');$countQ->execute([(int)$id]);$count=(int)$countQ->fetchColumn();
            if($count<1) throw new RuntimeException('Нужно дождаться хотя бы одного участника.');
            $pdo->prepare("UPDATE arcade_matches SET status='playing',current_index=0,round_started_at=NOW(3),updated_at=NOW() WHERE id=?")->execute([(int)$id]);
            $pdo->commit();
            redirect('arcade-match/'.(int)$id);
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();flash($e instanceof RuntimeException?$e->getMessage():'Не удалось запустить игру.');redirect('arcade-match/'.(int)$id);}
    }

    // Public QR/deep-link entry for Arcade. Joining only requires a nickname and avatar.
    if($action==='arcade-enter'&&$id&&isset($parts[2])){
        ensure_arcade_match_schema();
        $courseId=(int)$id;
        $code=strtoupper(preg_replace('/[^A-Z0-9]/','',(string)$parts[2]));
        if(strlen($code)!==6){http_response_code(404);exit('Некоректний код матчу.');}
        $matchQ=db()->prepare('SELECT m.* FROM arcade_matches m WHERE m.match_code=? AND m.course_id=? LIMIT 1');
        $matchQ->execute([$code,$courseId]);$match=$matchQ->fetch();
        if(!$match){http_response_code(404);exit('Матч не знайдено. Перевірте QR-код.');}
        $match['quiz_title']=arcade_match_title($match);

        $guestPlayer=arcade_session_player((int)$match['id']);
        if($guestPlayer) redirect('arcade-match/'.(int)$match['id']);
        if($u){
            $existingQ=db()->prepare('SELECT id FROM arcade_match_players WHERE match_id=? AND user_id=? LIMIT 1');
            $existingQ->execute([(int)$match['id'],(int)$u['id']]);
            if($existingQ->fetchColumn()) redirect('arcade-match/'.(int)$match['id']);
        }

        if($_SERVER['REQUEST_METHOD']==='POST'){
            check_csrf();
            $nickname=trim((string)($_POST['nickname']??''));
            $nickname=preg_replace('/[\x00-\x1F\x7F]/u','',$nickname)??$nickname;
            $nickname=function_exists('mb_substr')?mb_substr($nickname,0,30,'UTF-8'):substr($nickname,0,30);
            $avatar=(string)($_POST['avatar']??'🦊');
            $validAvatars=['🦊','🐼','🐸','🐱','🐯','🦄','🐙','🐨','🐵','🦁','🐧','🐲'];
            if($nickname==='') flash('Введіть імʼя, щоб приєднатися до гри.');
            elseif(!in_array($avatar,$validAvatars,true)) flash('Оберіть аватар.');
            else{
                $pdo=db();$pdo->beginTransaction();
                try{
                    $lockQ=$pdo->prepare('SELECT * FROM arcade_matches WHERE id=? FOR UPDATE');
                    $lockQ->execute([(int)$match['id']]);$locked=$lockQ->fetch();
                    if(!$locked) throw new RuntimeException('Матч не знайдено.');
                    if(($locked['status']??'')!=='waiting') throw new RuntimeException('Матч уже розпочався або завершився. Попросіть створити новий QR-код.');
                    $countQ=$pdo->prepare('SELECT COUNT(*) FROM arcade_match_players WHERE match_id=?');
                    $countQ->execute([(int)$match['id']]);$count=(int)$countQ->fetchColumn();
                    $userId=($u&&($u['role']??'')==='student')?(int)$u['id']:null;
                    if($userId){
                        $alreadyQ=$pdo->prepare('SELECT id FROM arcade_match_players WHERE match_id=? AND user_id=? LIMIT 1');
                        $alreadyQ->execute([(int)$match['id'],$userId]);
                        if($alreadyQ->fetchColumn()) throw new RuntimeException('Цей акаунт уже приєднався до матчу.');
                    }
                    $slot=$count+1;
                    $token=bin2hex(random_bytes(32));
                    $insert=$pdo->prepare('INSERT INTO arcade_match_players(match_id,user_id,player_slot,display_name,avatar,player_token_hash,answers_json) VALUES(?,?,?,?,?,?,?)');
                    $insert->execute([(int)$match['id'],$userId,$slot,$nickname,$avatar,hash('sha256',$token),'[]']);
                    $playerId=(int)$pdo->lastInsertId();
                    $pdo->commit();
                    if(!isset($_SESSION['arcade_guest_players'])||!is_array($_SESSION['arcade_guest_players'])) $_SESSION['arcade_guest_players']=[];
                    $_SESSION['arcade_guest_players'][(int)$match['id']]=['id'=>$playerId,'token'=>$token];
                    redirect('arcade-match/'.(int)$match['id']);
                }catch(Throwable $e){
                    if($pdo->inTransaction())$pdo->rollBack();
                    flash($e instanceof RuntimeException?$e->getMessage():'Не вдалося приєднатися до матчу.');
                }
            }
        }
        $countQ=db()->prepare('SELECT COUNT(*) FROM arcade_match_players WHERE match_id=?');
        $countQ->execute([(int)$match['id']]);$playerCount=(int)$countQ->fetchColumn();
        $joinError='';
        if(($match['status']??'')!=='waiting') $joinError='Матч уже розпочався або завершився. Попросіть організатора створити нову кімнату.';
        view('arcade/join',['match'=>$match,'courseId'=>$courseId,'code'=>$code,'playerCount'=>$playerCount,'joinError'=>$joinError,'me'=>$u]);exit;
    }

    if($action==='arcade-join'&&$id&&$_SERVER['REQUEST_METHOD']==='POST'){
        $u=require_login();check_csrf();ensure_arcade_match_schema();
        $courseId=(int)$id;$code=strtoupper(preg_replace('/[^A-Z0-9]/','',(string)($_POST['match_code']??'')));
        if(!can_access_course($courseId,$u)){http_response_code(403);exit('Forbidden');}
        if(($u['role']??'')!=='student'){flash('Игроками матча могут быть ученики. Учитель может создать матч и наблюдать за ним.');redirect('arcade-library/'.$courseId);}
        if(strlen($code)!==6){flash('Введите шестизначный код матча.');redirect('arcade-library/'.$courseId);}
        $pdo=db();$pdo->beginTransaction();
        try{
            $q=$pdo->prepare("SELECT * FROM arcade_matches WHERE match_code=? AND course_id=? AND status='waiting' LIMIT 1 FOR UPDATE");$q->execute([$code,$courseId]);$match=$q->fetch();
            if(!$match)throw new RuntimeException('Матч с таким кодом не найден или уже начался.');
            if(!assignment_allows((int)$match['quiz_id'],arcade_assignment_type((string)($match['quiz_type']??'normal')),$u))throw new RuntimeException('Этот квиз не назначен вам. Попросите учителя открыть доступ к заданию.');
            $existing=$pdo->prepare('SELECT id FROM arcade_match_players WHERE match_id=? AND user_id=?');$existing->execute([(int)$match['id'],(int)$u['id']]);
            if($existing->fetchColumn()){ $pdo->commit();redirect('arcade-match/'.(int)$match['id']); }
            $countQ=$pdo->prepare('SELECT COUNT(*) FROM arcade_match_players WHERE match_id=?');$countQ->execute([(int)$match['id']]);$count=(int)$countQ->fetchColumn();
            $slot=$count+1;
            $pdo->prepare('INSERT INTO arcade_match_players(match_id,user_id,player_slot,display_name,answers_json) VALUES(?,?,?,?,?)')
                ->execute([(int)$match['id'],(int)$u['id'],$slot,(string)$u['name'],'[]']);
            $count++;
            $matchId=(int)$match['id'];$pdo->commit();redirect('arcade-match/'.$matchId);
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();flash($e instanceof RuntimeException?$e->getMessage():'Не удалось присоединиться к матчу.');redirect('arcade-library/'.$courseId);}
    }

    if($action==='arcade-match'&&$id){
        ensure_arcade_match_schema();
        $q=db()->prepare('SELECT * FROM arcade_matches WHERE id=?');$q->execute([$id]);$match=$q->fetch();
        if(!$match){http_response_code(404);exit('Матч не знайдено.');}
        $guestPlayer=arcade_session_player((int)$id);
        $accountPlayer=null;
        if($u){$playerQ=db()->prepare('SELECT id FROM arcade_match_players WHERE match_id=? AND user_id=?');$playerQ->execute([$id,(int)$u['id']]);$accountPlayer=$playerQ->fetchColumn()?:null;}
        $isPlayer=(bool)$guestPlayer||(bool)$accountPlayer;
        $isCreator=$u&&(int)$match['created_by']===(int)$u['id'];
        $isCourseManager=$u&&in_array(($u['role']??''),['teacher','admin'],true)&&can_manage_course((int)$match['course_id'],$u);
        if(!$isPlayer&&!$isCreator&&!$isCourseManager){http_response_code(403);exit('Ця сторінка доступна учасникам за QR-кодом або організатору матчу.');}
        $quizTitle=arcade_match_title($match);
        view('arcade/match',['match'=>$match,'quizTitle'=>$quizTitle,'isPlayer'=>$isPlayer,'canLaunch'=>(bool)($isCreator||$isCourseManager),'me'=>$u]);exit;
    }

    if($action==='arcade-next'&&$id&&$_SERVER['REQUEST_METHOD']==='POST'){
        $u=require_login();check_csrf();ensure_arcade_match_schema();header('Content-Type: application/json; charset=utf-8');
        $preQ=db()->prepare('SELECT * FROM arcade_matches WHERE id=?');$preQ->execute([(int)$id]);$preMatch=$preQ->fetch();
        if(!$preMatch){http_response_code(404);echo json_encode(['ok'=>false,'error'=>'Матч не найден']);exit;}
        $isMatchCreator=(int)$preMatch['created_by']===(int)$u['id'];
        $isCourseManager=in_array(($u['role']??''),['teacher','admin'],true)&&can_manage_course((int)$preMatch['course_id'],$u);
        if(($preMatch['template_key']??'')!=='mole'||(!$isMatchCreator&&!$isCourseManager)){http_response_code(403);echo json_encode(['ok'=>false,'error'=>'Переключать вопросы может создатель этой игры или преподаватель курса.']);exit;}
        $pdo=db();$pdo->beginTransaction();
        try{
            $mq=$pdo->prepare('SELECT * FROM arcade_matches WHERE id=? FOR UPDATE');$mq->execute([(int)$id]);$locked=$mq->fetch();
            if(!$locked||($locked['status']??'')!=='playing')throw new RuntimeException('Матч уже завершён или ещё не запущен.');
            $questions=json_decode((string)$locked['questions_json'],true);if(!is_array($questions))$questions=[];
            if(!$questions)throw new RuntimeException('В матче нет вопросов.');
            $index=(int)$locked['current_index'];
            $expectedIndex=(int)($_POST['expected_index']??-1);
            if($expectedIndex!==$index)throw new RuntimeException('Вопрос уже изменился. Обновите состояние игры.');
            $playersQ=$pdo->prepare('SELECT * FROM arcade_match_players WHERE match_id=? ORDER BY player_slot FOR UPDATE');$playersQ->execute([(int)$id]);
            $players=$playersQ->fetchAll();
            $elapsedQ=$pdo->prepare('SELECT COALESCE(TIMESTAMPDIFF(MICROSECOND, round_started_at, NOW(3)) DIV 1000, 0) FROM arcade_matches WHERE id=?');$elapsedQ->execute([(int)$id]);
            $elapsedMs=max(0,(int)$elapsedQ->fetchColumn());
            // A manual teacher transition closes the current mole round. Players who did not
            // answer before the teacher advances are stored as misses exactly once.
            $players=arcade_mark_mole_misses_locked($locked,$questions,$players,$elapsedMs);
            if($index+1<count($questions)){
                $index++;
                $pdo->prepare('UPDATE arcade_matches SET current_index=?,round_started_at=NOW(3),updated_at=NOW() WHERE id=?')->execute([$index,(int)$id]);
                $status='playing';
            }else{
                $pdo->prepare("UPDATE arcade_matches SET status='finished',updated_at=NOW() WHERE id=?")->execute([(int)$id]);
                $playersQ=$pdo->prepare('SELECT * FROM arcade_match_players WHERE match_id=? ORDER BY player_slot FOR UPDATE');$playersQ->execute([(int)$id]);
                arcade_save_match_attempts_locked($locked,$questions,$playersQ->fetchAll());
                $status='finished';
            }
            $pdo->commit();echo json_encode(['ok'=>true,'status'=>$status,'question_number'=>$index+1,'total'=>count($questions)],JSON_UNESCAPED_UNICODE);exit;
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();http_response_code($e instanceof RuntimeException?409:500);echo json_encode(['ok'=>false,'error'=>$e instanceof RuntimeException?$e->getMessage():'Не удалось переключить вопрос.'],JSON_UNESCAPED_UNICODE);exit;}
    }

    if($action==='arcade-state'&&$id){
        $u=me();ensure_arcade_match_schema();header('Content-Type: application/json; charset=utf-8');
        $preQ=db()->prepare('SELECT * FROM arcade_matches WHERE id=?');$preQ->execute([(int)$id]);$preMatch=$preQ->fetch();
        if(!$preMatch){http_response_code(404);echo json_encode(['ok'=>false,'error'=>'Матч не знайдено']);exit;}
        $guestPlayer=arcade_session_player((int)$id);
        $accountPlayerId=null;
        if($u){$prePlayerQ=db()->prepare('SELECT id FROM arcade_match_players WHERE match_id=? AND user_id=?');$prePlayerQ->execute([(int)$id,(int)$u['id']]);$accountPlayerId=$prePlayerQ->fetchColumn()?:null;}
        $isCreator=$u&&(int)$preMatch['created_by']===(int)$u['id'];
        $isCourseManager=$u&&in_array(($u['role']??''),['teacher','admin'],true)&&can_access_course((int)$preMatch['course_id'],$u);
        if(!$guestPlayer&&!$accountPlayerId&&!$isCreator&&!$isCourseManager){http_response_code(403);echo json_encode(['ok'=>false,'error'=>'Немає доступу до матчу']);exit;}
        $selfPlayerId=$guestPlayer?(int)$guestPlayer['id']:(int)$accountPlayerId;
        $match=arcade_sync_match_round((int)$id);
        if(!$match){http_response_code(404);echo json_encode(['ok'=>false,'error'=>'Матч недоступний']);exit;}
        $playersQ=db()->prepare('SELECT p.*,u.name account_name FROM arcade_match_players p LEFT JOIN users u ON u.id=p.user_id WHERE p.match_id=? ORDER BY p.player_slot');$playersQ->execute([(int)$id]);$players=$playersQ->fetchAll();
        $self=null;foreach($players as &$player){
            $player['is_self']=$selfPlayerId>0&&(int)$player['id']===$selfPlayerId;
            $player['lives']=max(0,3-(int)($player['wrong_count']??0));
            $player['eliminated']=($match['template_key']??'')==='bird'&&$player['lives']<=0;
            $history=json_decode((string)($player['answers_json']??'[]'),true);
            if(!is_array($history))$history=[];
            $player['error_count']=0;$player['missed_count']=0;$player['last_answer_missed']=false;
            $player['round_hit_count']=0;$player['round_correct_hits']=0;$player['round_wrong_hits']=0;
            foreach($history as $answerRecord){
                if(!is_array($answerRecord))continue;
                $given=trim((string)($answerRecord['answer']??''));
                if($given==='')$player['missed_count']++;
                elseif(empty($answerRecord['is_correct']))$player['error_count']++;
                if((int)($answerRecord['question_index']??-1)===(int)$match['current_index']){
                    $player['last_answer_missed']=($given==='');
                    if(($match['template_key']??'')==='mole' && !empty($answerRecord['mole_hit'])){
                        $player['round_hit_count']++;
                        if(!empty($answerRecord['is_correct']))$player['round_correct_hits']++;
                        else $player['round_wrong_hits']++;
                    }
                }
            }
            if($player['is_self'])$self=$player;
            unset($player['answers_json'],$player['player_token_hash']);
        }unset($player);
        $realPlayerCount=count($players);
        $ghostAdded=false;
        if($realPlayerCount===1 && in_array(($match['status']??''),['playing','finished'],true)){
            $questionsForGhost=json_decode((string)$match['questions_json'],true);if(!is_array($questionsForGhost))$questionsForGhost=[];
            $ghostProgress=0;$ghostScore=0;$ghostCorrect=0;$ghostWrong=0;$ghostFast=0;$ghostLastIndex=-1;$ghostLastCorrect=null;
            $ghostTotal=count($questionsForGhost);$ghostCurrent=(int)$match['current_index'];
            $ghostElapsed=0;
            if(($match['status']??'')==='playing'){$eq=db()->prepare('SELECT COALESCE(TIMESTAMPDIFF(MICROSECOND, round_started_at, NOW(3)) DIV 1000, 0) FROM arcade_matches WHERE id=?');$eq->execute([(int)$id]);$ghostElapsed=max(0,(int)$eq->fetchColumn());}
            $completedGhostQuestions=($match['status']??'')==='finished'?$ghostTotal:max(0,min($ghostCurrent,$ghostTotal));
            for($gi=0;$gi<$completedGhostQuestions;$gi++){
                $hash=hash('sha256',(string)$match['match_code'].':ghost:'.$gi);$roll=hexdec(substr($hash,0,6))%100;$delay=4200+(hexdec(substr($hash,6,4))%6500);$correct=$roll<78;$points=$correct?max(1,5-(int)floor($delay/5000)):0;
                $ghostProgress+=$points;$ghostScore+=$correct?1:0;$ghostCorrect+=$correct?1:0;$ghostWrong+=$correct?0:1;$ghostFast+=($correct&&$delay<=5000)?1:0;$ghostLastIndex=$gi;$ghostLastCorrect=$correct;
            }
            if(($match['status']??'')==='playing'&&$ghostCurrent<$ghostTotal&&(($match['template_key']??'')!=='bird'||$ghostWrong<3)){
                $hash=hash('sha256',(string)$match['match_code'].':ghost:'.$ghostCurrent);$delay=4200+(hexdec(substr($hash,6,4))%6500);
                if($ghostElapsed>=$delay){$correct=(hexdec(substr($hash,0,6))%100)<78;$points=$correct?max(1,5-(int)floor($delay/5000)):0;$ghostProgress+=$points;$ghostScore+=$correct?1:0;$ghostCorrect+=$correct?1:0;$ghostWrong+=$correct?0:1;$ghostFast+=($correct&&$delay<=5000)?1:0;$ghostLastIndex=$ghostCurrent;$ghostLastCorrect=$correct;}
            }
            $players[]=['id'=>0,'match_id'=>(int)$id,'user_id'=>null,'player_slot'=>0,'display_name'=>'ИИ-призрак','avatar'=>($match['template_key']==='race'?'🏎️':($match['template_key']==='tug'?'🤖':($match['template_key']==='rocket'?'🚀':($match['template_key']==='tower'?'🏗️':($match['template_key']==='treasure'?'🧭':($match['template_key']==='bird'?'🐦':'🐹')))))),'progress'=>$ghostProgress,'score'=>$ghostScore,'correct_count'=>$ghostCorrect,'wrong_count'=>$ghostWrong,'fast_count'=>$ghostFast,'last_answer_index'=>$ghostLastIndex,'last_is_correct'=>$ghostLastCorrect,'lives'=>max(0,3-$ghostWrong),'eliminated'=>($match['template_key']==='bird'&&$ghostWrong>=3),'is_self'=>false,'is_ghost'=>true,'answers_json'=>'[]'];
            $ghostAdded=true;
        }
        $quizTitle=arcade_match_title($match);
        $questions=json_decode((string)$match['questions_json'],true);if(!is_array($questions))$questions=[];
        $idx=(int)$match['current_index'];$question=null;$remaining=20000;$selfLastAnswer=null;
        if($self){
            $selfAnswers=json_decode((string)($self['answers_json']??'[]'),true);
            if(is_array($selfAnswers))foreach($selfAnswers as $savedAnswer){
                if(is_array($savedAnswer)&&(int)($savedAnswer['question_index']??-1)===$idx){$selfLastAnswer=(string)($savedAnswer['answer']??'');break;}
            }
        }
        if(($match['status']??'')==='playing'&&isset($questions[$idx])){
            $elapsedQ=db()->prepare('SELECT COALESCE(TIMESTAMPDIFF(MICROSECOND, round_started_at, NOW(3)) DIV 1000, 0) FROM arcade_matches WHERE id=?');$elapsedQ->execute([(int)$id]);$elapsed=(int)$elapsedQ->fetchColumn();$remaining=max(0,20000-$elapsed);
            $qRow=$questions[$idx];$question=['id'=>(int)$qRow['id'],'prompt'=>(string)$qRow['prompt'],'image_url'=>!empty($qRow['image_path'])?asset_url((string)$qRow['image_path']):null,'options'=>array_values($qRow['options']??[])];
        }
        $winner=null;$draw=false;$teamScores=null;
        if(($match['status']??'')==='finished'&&count($players)>=2){
            if(($match['template_key']??'')==='tug'){
                $blueScore=0;$redScore=0;
                foreach($players as $teamPlayer){
                    $isGhost=!empty($teamPlayer['is_ghost']);
                    $slot=(int)($teamPlayer['player_slot']??0);
                    if($isGhost||$slot%2===0)$redScore+=(int)($teamPlayer['progress']??0);
                    else $blueScore+=(int)($teamPlayer['progress']??0);
                }
                $teamScores=['blue'=>$blueScore,'red'=>$redScore];
                $draw=$blueScore===$redScore;
                $winner=$draw?null:($blueScore>$redScore?'Синяя команда':'Красная команда');
            }else{
                $ranked=$players;usort($ranked,static function($a,$b){$cmp=(int)$b['progress']<=>(int)$a['progress'];if($cmp!==0)return $cmp;$cmp=(int)$b['correct_count']<=>(int)$a['correct_count'];if($cmp!==0)return $cmp;return (int)$b['fast_count']<=>(int)$a['fast_count'];});
                $same=(int)$ranked[0]['progress']===(int)$ranked[1]['progress']&&(int)$ranked[0]['correct_count']===(int)$ranked[1]['correct_count']&&(int)$ranked[0]['fast_count']===(int)$ranked[1]['fast_count'];
                $draw=$same;$winner=$same?null:(string)($ranked[0]['display_name']?:($ranked[0]['account_name']??'Игрок'));
            }
        }
        $roundAnsweredCount=0;$roundClosed=false;
        if(($match['template_key']??'')==='mole'&&($match['status']??'')==='playing'){
            foreach($players as $roundPlayer){
                // The solo-mode ghost is a visual opponent, not a real participant.
                if(!empty($roundPlayer['is_ghost']))continue;
                if((int)($roundPlayer['round_hit_count']??0)>0)$roundAnsweredCount++;
            }
            // A player may hit many moles during the same question. The round only
            // closes when the shared timer expires, never after the first hit per player.
            $roundClosed=$remaining<=0;
        }
        $roundTotalHits=0;$roundCorrectHits=0;$roundWrongHits=0;
        if(($match['template_key']??'')==='mole'){
            foreach($players as $roundPlayer){
                $roundTotalHits+=(int)($roundPlayer['round_hit_count']??0);
                $roundCorrectHits+=(int)($roundPlayer['round_correct_hits']??0);
                $roundWrongHits+=(int)($roundPlayer['round_wrong_hits']??0);
            }
        }
        echo json_encode(['ok'=>true,'status'=>$match['status'],'code'=>$match['match_code'],'template'=>$match['template_key'],'quiz_title'=>$quizTitle??'QuizSpace Arcade','total'=>count($questions),'current_index'=>$idx,'question_number'=>$idx+1,'remaining_ms'=>$remaining,'round_closed'=>$roundClosed,'round_answered_count'=>$roundAnsweredCount,'round_player_count'=>$realPlayerCount,'round_total_hits'=>$roundTotalHits,'round_correct_hits'=>$roundCorrectHits,'round_wrong_hits'=>$roundWrongHits,'question'=>$question,'players'=>$players,'self_player_id'=>$self?$selfPlayerId:null,'self_answered'=>$self&&(($match['template_key']??'')!=='mole')&&(((int)$self['last_answer_index']===$idx)||(($match['template_key']??'')==='bird'&&(int)($self['wrong_count']??0)>=3))&&(($match['status']??'')==='playing'),'self_eliminated'=>$self&&($match['template_key']??'')==='bird'&&(int)($self['wrong_count']??0)>=3,'self_last_correct'=>$self&&((int)$self['last_answer_index']===$idx)?(bool)$self['last_is_correct']:null,'self_last_answer'=>$selfLastAnswer,'winner'=>$winner,'draw'=>$draw,'team_scores'=>$teamScores,'attempt_url'=>($self&&!empty($self['attempt_id']))?url('attempt-result/'.(int)$self['attempt_id']):null],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit;
    }

    if($action==='arcade-answer'&&$id&&$_SERVER['REQUEST_METHOD']==='POST'){
        $u=me();check_csrf();ensure_arcade_match_schema();header('Content-Type: application/json; charset=utf-8');
        $preQ=db()->prepare('SELECT * FROM arcade_matches WHERE id=?');$preQ->execute([(int)$id]);$preMatch=$preQ->fetch();
        if(!$preMatch){http_response_code(404);echo json_encode(['ok'=>false,'error'=>'Матч не знайдено']);exit;}
        $guestPlayer=arcade_session_player((int)$id);
        $accountPlayerId=null;
        if($u){$prePlayerQ=db()->prepare('SELECT id FROM arcade_match_players WHERE match_id=? AND user_id=?');$prePlayerQ->execute([(int)$id,(int)$u['id']]);$accountPlayerId=$prePlayerQ->fetchColumn()?:null;}
        $playerId=$guestPlayer?(int)$guestPlayer['id']:(int)$accountPlayerId;
        if($playerId<1){http_response_code(403);echo json_encode(['ok'=>false,'error'=>'Ви не є учасником цього матчу. Приєднайтеся за QR-кодом.']);exit;}
        // All Arcade games, including Whack-a-Mole, use the same server timer and round sync.
        $match=arcade_sync_match_round((int)$id);
        if(!$match||($match['status']??'')!=='playing'){http_response_code(409);echo json_encode(['ok'=>false,'error'=>'Матч уже завершено або ще не розпочався.']);exit;}
        $pdo=db();$pdo->beginTransaction();
        try{
            $mq=$pdo->prepare('SELECT * FROM arcade_matches WHERE id=? FOR UPDATE');$mq->execute([(int)$id]);$locked=$mq->fetch();
            if(!$locked||$locked['status']!=='playing')throw new RuntimeException('Матч завершено.');
            $idx=(int)$locked['current_index'];$postedIndex=(int)($_POST['question_index']??-1);
            if($postedIndex!==$idx)throw new RuntimeException('Питання вже змінилося.');
            $pq=$pdo->prepare('SELECT * FROM arcade_match_players WHERE id=? AND match_id=? FOR UPDATE');$pq->execute([$playerId,(int)$id]);$player=$pq->fetch();
            if(!$player)throw new RuntimeException('Учасник матчу не знайдений.');
            $template=(string)$locked['template_key'];
            if($template!=='mole' && (int)$player['last_answer_index']===$idx)throw new RuntimeException('Відповідь на це питання вже прийнята.');
            if($template==='bird'&&(int)$player['wrong_count']>=3)throw new RuntimeException('У вас закончились три жизни. Выбывший игрок больше не может отвечать.');
            $questions=json_decode((string)$locked['questions_json'],true);if(!is_array($questions)||!isset($questions[$idx]))throw new RuntimeException('Питання не знайдено.');
            $elapsedQ=$pdo->prepare('SELECT COALESCE(TIMESTAMPDIFF(MICROSECOND, round_started_at, NOW(3)) DIV 1000, 0) FROM arcade_matches WHERE id=?');$elapsedQ->execute([(int)$id]);$elapsedMs=max(0,(int)$elapsedQ->fetchColumn());
            if($elapsedMs>=20000)throw new RuntimeException('Час на відповідь завершився. Раунд уже завершено.');
            $question=$questions[$idx];$answer=trim((string)($_POST['answer']??''));$answer=function_exists('mb_substr')?mb_substr($answer,0,1000):substr($answer,0,1000);
            $answerKey=quiz_text_key($answer);
            $allowedOptions=array_map(static fn($option)=>quiz_text_key((string)$option),is_array($question['options']??null)?$question['options']:[]);
            if($answerKey===''||!in_array($answerKey,$allowedOptions,true))throw new RuntimeException('Оберіть один із варіантів, що показані на ігровому полі.');
            $correct=$answerKey===quiz_text_key((string)$question['correct_answer']);
            $answers=json_decode((string)$player['answers_json'],true);if(!is_array($answers))$answers=[];
            $hitToken='';
            if($template==='mole'){
                $hitToken=trim((string)($_POST['hit_token']??''));
                if(!preg_match('/^[A-Za-z0-9._:-]{1,100}$/',$hitToken))throw new RuntimeException('Не вдалося визначити появу крота. Натисніть на нього ще раз.');
                $lastMoleElapsed=null;
                foreach(array_reverse($answers) as $savedHit){
                    if(!is_array($savedHit)||(int)($savedHit['question_index']??-1)!==$idx||empty($savedHit['mole_hit']))continue;
                    if(hash_equals((string)($savedHit['hit_token']??''),$hitToken))throw new RuntimeException('Цього крота вже вдарили. Чекайте наступного.');
                    $lastMoleElapsed=(int)($savedHit['elapsed_ms']??0);
                    break;
                }
                // Prevent scripted rapid-fire requests while allowing every new mole
                // appearance to be hit normally (the next animal appears after a short gap).
                if($lastMoleElapsed!==null && ($elapsedMs-$lastMoleElapsed)<250)throw new RuntimeException('Зачекайте наступного крота.');
            }
            $scored=$correct;
            $points=$correct ? ($template==='mole' ? 1 : max(1,5-(int)floor($elapsedMs/5000))) : 0;
            $progress=(int)$player['progress'];
            if($correct)$progress+=$points;elseif($template==='race')$progress=max(0,$progress-1);
            $answerRecord=['question_index'=>$idx,'question_id'=>(int)$question['id'],'answer'=>$answer,'is_correct'=>$correct,'elapsed_ms'=>$elapsedMs,'points'=>$points];
            if($template==='mole'){$answerRecord['mole_hit']=true;$answerRecord['hit_token']=$hitToken;}
            $answers[]=$answerRecord;
            $pdo->prepare('UPDATE arcade_match_players SET progress=?,score=score+?,correct_count=correct_count+?,wrong_count=wrong_count+?,fast_count=fast_count+?,last_answer_index=?,last_is_correct=?,answers_json=? WHERE id=?')
                ->execute([$progress,$points,$scored?1:0,$correct?0:1,($correct&&$elapsedMs<=5000)?1:0,$idx,$correct?1:0,json_encode($answers,JSON_UNESCAPED_UNICODE), (int)$player['id']]);
            $pdo->commit();
            echo json_encode(['ok'=>true,'correct'=>$correct,'scored'=>$scored,'points'=>$points,'elapsed_ms'=>$elapsedMs,'correct_count'=>(int)$player['correct_count']+($scored?1:0),'wrong_count'=>(int)$player['wrong_count']+($correct?0:1),'lives'=>max(0,3-(int)$player['wrong_count']-(($correct||$template==='mole')?0:1))],JSON_UNESCAPED_UNICODE);exit;
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();http_response_code($e instanceof RuntimeException?409:500);echo json_encode(['ok'=>false,'error'=>$e instanceof RuntimeException?$e->getMessage():'Не вдалося зберегти відповідь.'],JSON_UNESCAPED_UNICODE);exit;}
    }

    if($action==='arcade-play'&&$id){
        // Legacy single-player URLs now return to the multiplayer match launcher.
        $q=db()->prepare('SELECT course_id FROM quizzes WHERE id=?');$q->execute([$id]);$courseId=(int)$q->fetchColumn();
        if(!$courseId){http_response_code(404);exit('Квиз не найден.');}
        redirect('arcade-library/'.$courseId);
    }

    if($action==='bank'&&$id){
        require_role('teacher','admin');if(!can_manage_course($id,$u))exit('Forbidden');
        if($_SERVER['REQUEST_METHOD']==='POST'){check_csrf();foreach($_POST['question_text']??[] as $i=>$t){$t=trim($t);$ans=trim($_POST['correct_answer'][$i]??'');if($t===''||$ans==='')continue;$img=upload_image('image_'.$i);$imgUrl=trim((string)($_POST['image_url'][$i]??''));if(!$img&&preg_match('~^https?://~i',$imgUrl))$img=$imgUrl;db()->prepare('INSERT INTO bank_questions(course_id,question_text,correct_answer,topic,image_path) VALUES(?,?,?,?,?)')->execute([$id,$t,$ans,trim($_POST['topic'][$i]??''),$img]);}flash('Питання додані.');redirect('course/'.$id);}
        view('bank/form',['courseId'=>$id,'me'=>$u]);exit;
    }
    if($action==='bank-edit'&&$id){
        require_role('teacher','admin');$s=db()->prepare('SELECT b.*,c.teacher_id FROM bank_questions b JOIN courses c ON c.id=b.course_id WHERE b.id=?');$s->execute([$id]);$q=$s->fetch();if(!$q||!can_manage_course((int)$q['course_id'],$u))exit('Forbidden');
        if($_SERVER['REQUEST_METHOD']==='POST'){check_csrf();$old=$q['image_path'];$img=upload_image('image');$imgUrl=trim((string)($_POST['image_url']??''));if(!$img&&preg_match('~^https?://~i',$imgUrl))$img=$imgUrl;$path=$img?:$old;db()->prepare('UPDATE bank_questions SET question_text=?,correct_answer=?,topic=?,image_path=? WHERE id=?')->execute([trim($_POST['question_text']),trim($_POST['correct_answer']),trim($_POST['topic']),$path,$id]);if($img)delete_file($old);flash('Питання оновлено.');redirect('course/'.$q['course_id']);}
        view('bank/edit',['q'=>$q,'me'=>$u]);exit;
    }

    if($action==='bank-play'&&$id){
        $s=db()->prepare('SELECT * FROM bank_questions WHERE course_id=? ORDER BY RAND()');$s->execute([$id]);$bank=$s->fetchAll();if(!$bank)exit('Банк пуст');if(!can_access_course($id,$u))exit('Forbidden');
        $bank=array_slice($bank,0,min(20,count($bank)));
        foreach($bank as &$q){$others=$bank;$wrong=[];shuffle($others);foreach($others as $o){if($o['id']!=$q['id'] && $o['correct_answer']!==$q['correct_answer'] && !in_array($o['correct_answer'],$wrong,true)){$wrong[]=$o['correct_answer'];if(count($wrong)===3)break;}}$opts=array_merge([$q['correct_answer']],$wrong);shuffle($opts);$q['options']=$opts;}
        if($_SERVER['REQUEST_METHOD']==='POST'){
            check_csrf();$score=0;$pdo=db();
            try{
                $pdo->beginTransaction();$attempt=$pdo->prepare('INSERT INTO attempts(student_id,course_id,type,material_id,total) VALUES(?,?,?,?,?)');
                $attempt->execute([$u['id'],$id,'bank',$id,count($bank)]);$aid=(int)$pdo->lastInsertId();
                $ins=$pdo->prepare('INSERT INTO result_answers(attempt_id,bank_question_id,prompt,given_answer,correct_answer,is_correct) VALUES(?,?,?,?,?,?)');
                foreach($bank as $q){$given=(string)($_POST['q'][$q['id']]??'');$ok=hash_equals((string)$q['correct_answer'],$given);if($ok)$score++;$ins->execute([$aid,$q['id'],$q['question_text'],$given,$q['correct_answer'],$ok?1:0]);}
                $pdo->prepare('UPDATE attempts SET score=? WHERE id=?')->execute([$score,$aid]);$pdo->commit();redirect('attempt-result/'.$aid);
            }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();quizspace_log_failure('bank-attempt-save',$e,['stage'=>'bank_attempt_transaction','task_id'=>$id]);throw $e;}
        }
        view('bank/play',['courseId'=>$id,'questions'=>$bank,'me'=>$u]);exit;
    }

    
    if($action==='flashcard-quiz-create'&&$id){
        require_role('teacher','admin');ensure_flashcard_audio_schema();$courseId=$id;if(!can_manage_course($courseId,$u))exit('Forbidden');
        if($_SERVER['REQUEST_METHOD']==='POST'){
            check_csrf();$title=trim($_POST['title']??'');$front=$_POST['front']??[];$back=$_POST['back']??[];
            if($title===''){flash('Введите название квиза.');redirect('flashcard-quiz-create/'.$courseId);}
            $keys=$_POST['card_key']??[];$fUrls=$_POST['front_audio_url']??[];$bUrls=$_POST['back_audio_url']??[];$valid=[];$n=max(count((array)$front),count((array)$back));
            for($i=0;$i<$n;$i++){
                $key=(int)($keys[$i]??$i);$a=trim((string)($front[$i]??''));$b=trim((string)($back[$i]??''));
                $fi=upload_image('front_image_'.$key);$bi=upload_image('back_image_'.$key);$fiu=trim((string)($_POST['front_image_url'][$key]??''));$biu=trim((string)($_POST['back_image_url'][$key]??''));if(!$fi&&preg_match('~^https?://~i',$fiu))$fi=$fiu;if(!$bi&&preg_match('~^https?://~i',$biu))$bi=$biu;$fa=upload_audio('front_audio_'.$key);$ba=upload_audio('back_audio_'.$key);
                $fa=$fa?:trim((string)($fUrls[$i]??''));$ba=$ba?:trim((string)($bUrls[$i]??''));
                if($a!==''||$b!==''||$fi||$bi||$fa||$ba)$valid[]=[$a,$b,$fi,$bi,$fa,$ba,$key];
            }
            if(count($valid)<2){flash('Добавьте минимум 2 карточки.');redirect('flashcard-quiz-create/'.$courseId);}
            db()->beginTransaction();
            try{
                require_quiz_type_capacity($u,$courseId,'flashcards');
                db()->prepare("INSERT INTO quizzes(course_id,title,description,quiz_type) VALUES(?,?,?,'flashcards')")->execute([$courseId,$title,'Интерактивные обычные карточки']);
                $qid=(int)db()->lastInsertId();
                foreach($valid as $r){
                    // Audio and image columns are guaranteed by ensure_flashcard_audio_schema() above.
                    $st=db()->prepare('INSERT INTO flashcards(course_id,quiz_id,front_text,back_text,front_image_path,back_image_path,front_audio_path,back_audio_path) VALUES(?,?,?,?,?,?,?,?)');
                    $st->execute([$courseId,$qid,$r[0],$r[1],$r[2],$r[3],$r[4],$r[5]]);
                }
                db()->commit();flash('Квиз с карточками создан.');redirect('course/'.$courseId);
            }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
        }
        view('special/flashcard-quiz-form',['courseId'=>$courseId,'me'=>$u]);exit;
    }

    if($action==='flashcards-legacy'&&$id){
        require_role('teacher','admin');if(!can_manage_course($id,$u))exit('Forbidden');
        if($_SERVER['REQUEST_METHOD']==='POST'){
            check_csrf();
            $hasAny=db()->prepare('SELECT COUNT(*) FROM flashcards WHERE course_id=? AND quiz_id IS NULL');$hasAny->execute([$id]);if(!(int)$hasAny->fetchColumn())require_quiz_type_capacity($u,$id,'legacy-flashcards');
            foreach($_POST['front']??[] as $i=>$front){
                $front=trim($front);$back=trim($_POST['back'][$i]??'');$fid=(int)($_POST['flashcard_id'][$i]??0);
                if($front===''&&$back==='')continue;
                $fi=upload_image('front_image_'.$i);$bi=upload_image('back_image_'.$i);
                if($fid){$old=db()->prepare('SELECT id,front_image_path,back_image_path FROM flashcards WHERE id=? AND course_id=? AND quiz_id IS NULL');$old->execute([$fid,$id]);$row=$old->fetch();if($row){$fi=$fi?:$row['front_image_path'];$bi=$bi?:$row['back_image_path'];db()->prepare('UPDATE flashcards SET front_text=?,back_text=?,front_image_path=?,back_image_path=? WHERE id=?')->execute([$front,$back,$fi,$bi,$fid]);continue;}}
                db()->prepare('INSERT INTO flashcards(course_id,front_text,back_text,front_image_path,back_image_path) VALUES(?,?,?,?,?)')->execute([$id,$front,$back,$fi,$bi]);
            }
            flash('Картки додані.');redirect('course/'.$id);
        }
        view('flashcards/form',['courseId'=>$id,'me'=>$u]);exit;
    }
    if($action==='flashcard-edit-legacy'&&$id){
        require_role('teacher','admin');
        $s=db()->prepare('SELECT f.*,c.teacher_id,c.title course_title FROM flashcards f JOIN courses c ON c.id=f.course_id WHERE f.id=?');
        $s->execute([$id]);$card=$s->fetch();
        if(!$card||!can_manage_course((int)$card['course_id'],$u))exit('Forbidden');
        if($_SERVER['REQUEST_METHOD']==='POST'){
            check_csrf();
            $front=trim($_POST['front_text']??'');$back=trim($_POST['back_text']??'');
            if($front===''){flash('Заповніть лицьову сторону.');redirect('flashcard-edit/'.$id);}
            $fi=upload_image('front_image');$bi=upload_image('back_image');
            if($fi){delete_file($card['front_image_path']);$card['front_image_path']=$fi;}
            if($bi){delete_file($card['back_image_path']);$card['back_image_path']=$bi;}
            db()->prepare('UPDATE flashcards SET front_text=?,back_text=?,front_image_path=?,back_image_path=? WHERE id=?')
              ->execute([$front,$back,$card['front_image_path'],$card['back_image_path'],$id]);
            flash('Картку оновлено.');redirect('course/'.$card['course_id']);
        }
        view('flashcards/edit',['card'=>$card,'me'=>$u]);exit;
    }
    if($action==='matching'&&$id){
        require_role('teacher','admin');if(!can_manage_course($id,$u))exit('Forbidden');
        if($_SERVER['REQUEST_METHOD']==='POST'){
            check_csrf();$title=trim((string)($_POST['title']??''));
            if($title===''){flash('Введіть назву.');redirect('matching/'.$id);}
            $prompts=is_array($_POST['prompt']??null)?$_POST['prompt']:[];
            $answers=is_array($_POST['answer']??null)?$_POST['answer']:[];
            $valid=[];
            foreach($prompts as $i=>$prompt){
                $prompt=trim((string)$prompt);$answer=trim((string)($answers[$i]??''));
                if($prompt!==''&&$answer!=='')$valid[(string)$i]=[$prompt,$answer];
            }
            if(count($valid)<2){flash('Потрібно щонайменше 2 заповнені пари.');redirect('matching/'.$id);}
            $pdo=db();$pdo->beginTransaction();
            try{
                require_quiz_type_capacity($u,$id,'matching');
                ensure_interaction_settings_schema();$mSettingsJson=!empty($_POST['interaction_settings_present'])?json_encode(qs_extract_interaction_settings_from_post($_POST,'matching'),JSON_UNESCAPED_UNICODE):null;$pdo->prepare('INSERT INTO matching_sets(course_id,title,description,interaction_settings_json) VALUES(?,?,?,?)')->execute([$id,$title,trim((string)($_POST['description']??'')),$mSettingsJson]);
                $sid=(int)$pdo->lastInsertId();
                $insertPair=$pdo->prepare('INSERT INTO matching_pairs(set_id,prompt,answer,prompt_image_path,answer_image_path) VALUES(?,?,?,?,?)');
                foreach($valid as $i=>[$prompt,$answer]){
                    $promptImage=upload_image('prompt_image_'.$i);$answerImage=upload_image('answer_image_'.$i);
                    $promptUrl=trim((string)($_POST['prompt_image_url'][$i]??''));$answerUrl=trim((string)($_POST['answer_image_url'][$i]??''));
                    if(!$promptImage&&preg_match('~^https?://~i',$promptUrl))$promptImage=$promptUrl;
                    if(!$answerImage&&preg_match('~^https?://~i',$answerUrl))$answerImage=$answerUrl;
                    $insertPair->execute([$sid,$prompt,$answer,$promptImage,$answerImage]);
                }
                $pdo->commit();flash('Сопоставлення створено: '.count($valid).' пар.');redirect('course/'.$id);
            }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();flash($e instanceof RuntimeException?$e->getMessage():'Не вдалося зберегти сопоставлення.');redirect('matching/'.$id);}
        }
        view('matching/form',['courseId'=>$id,'me'=>$u,'set'=>null,'pairs'=>[]]);exit;
    }
    if($action==='matching-edit'&&$id){
        require_role('teacher','admin');
        $s=db()->prepare('SELECT ms.*,c.teacher_id,c.title course_title FROM matching_sets ms JOIN courses c ON c.id=ms.course_id WHERE ms.id=?');
        $s->execute([$id]);$set=$s->fetch();
        if(!$set||!can_manage_course((int)$set['course_id'],$u))exit('Forbidden');
        $p=db()->prepare('SELECT * FROM matching_pairs WHERE set_id=? ORDER BY id');$p->execute([$id]);$pairs=$p->fetchAll();
        if($_SERVER['REQUEST_METHOD']==='POST'){
            check_csrf();$title=trim((string)($_POST['title']??''));$prompts=is_array($_POST['prompt']??null)?$_POST['prompt']:[];$answers=is_array($_POST['answer']??null)?$_POST['answer']:[];$ids=is_array($_POST['pair_id']??null)?$_POST['pair_id']:[];
            if($title===''){flash('Введіть назву.');redirect('matching-edit/'.$id);}
            $valid=[];
            foreach($prompts as $i=>$prompt){$prompt=trim((string)$prompt);$answer=trim((string)($answers[$i]??''));if($prompt!==''&&$answer!=='')$valid[(string)$i]=[$prompt,$answer];}
            if(count($valid)<2){flash('Потрібно щонайменше 2 заповнені пари.');redirect('matching-edit/'.$id);}
            $pdo=db();$pdo->beginTransaction();$deleteAfterCommit=[];
            try{
                ensure_interaction_settings_schema();$mSettingsJson=!empty($_POST['interaction_settings_present'])?json_encode(qs_extract_interaction_settings_from_post($_POST,'matching'),JSON_UNESCAPED_UNICODE):null;if($mSettingsJson!==null)$pdo->prepare('UPDATE matching_sets SET title=?,description=?,interaction_settings_json=? WHERE id=?')->execute([$title,trim((string)($_POST['description']??'')),$mSettingsJson,$id]);else $pdo->prepare('UPDATE matching_sets SET title=?,description=? WHERE id=?')->execute([$title,trim((string)($_POST['description']??'')),$id]);
                $insertPair=$pdo->prepare('INSERT INTO matching_pairs(set_id,prompt,answer,prompt_image_path,answer_image_path) VALUES(?,?,?,?,?)');
                $updatePair=$pdo->prepare('UPDATE matching_pairs SET prompt=?,answer=?,prompt_image_path=?,answer_image_path=? WHERE id=? AND set_id=?');
                $keep=[];
                foreach($valid as $i=>[$prompt,$answer]){
                    $pairId=(int)($ids[$i]??0);$old=null;
                    if($pairId>0){$oldQ=$pdo->prepare('SELECT prompt_image_path,answer_image_path FROM matching_pairs WHERE id=? AND set_id=?');$oldQ->execute([$pairId,$id]);$old=$oldQ->fetch()?:null;if(!$old)$pairId=0;}
                    $promptImage=upload_image('prompt_image_'.$i);$answerImage=upload_image('answer_image_'.$i);
                    $promptUrl=trim((string)($_POST['prompt_image_url'][$i]??''));$answerUrl=trim((string)($_POST['answer_image_url'][$i]??''));
                    if(!$promptImage&&preg_match('~^https?://~i',$promptUrl))$promptImage=$promptUrl;
                    if(!$answerImage&&preg_match('~^https?://~i',$answerUrl))$answerImage=$answerUrl;
                    if(!$promptImage)$promptImage=$old['prompt_image_path']??null;
                    elseif($old&&($old['prompt_image_path']??null)!==$promptImage)$deleteAfterCommit[]=$old['prompt_image_path']??null;
                    if(!$answerImage)$answerImage=$old['answer_image_path']??null;
                    elseif($old&&($old['answer_image_path']??null)!==$answerImage)$deleteAfterCommit[]=$old['answer_image_path']??null;
                    if($pairId>0){$updatePair->execute([$prompt,$answer,$promptImage,$answerImage,$pairId,$id]);$keep[]=$pairId;}
                    else{$insertPair->execute([$id,$prompt,$answer,$promptImage,$answerImage]);$keep[]=(int)$pdo->lastInsertId();}
                }
                if($keep){$marks=implode(',',array_fill(0,count($keep),'?'));$pdo->prepare("DELETE FROM matching_pairs WHERE set_id=? AND id NOT IN ($marks)")->execute(array_merge([$id],$keep));}
                $pdo->commit();
                foreach($deleteAfterCommit as $oldPath)if($oldPath)delete_file($oldPath);
                flash('Сопоставлення оновлено: '.count($keep).' пар.');redirect('course/'.$set['course_id']);
            }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();flash($e instanceof RuntimeException?$e->getMessage():'Не вдалося зберегти зміни сопоставлення.');redirect('matching-edit/'.$id);}
        }
        view('matching/form',['courseId'=>$set['course_id'],'me'=>$u,'set'=>$set,'pairs'=>$pairs]);exit;
    }
    if($action==='matching-play'&&$id){
        $s=db()->prepare('SELECT ms.*,c.id course_id FROM matching_sets ms JOIN courses c ON c.id=ms.course_id WHERE ms.id=?');$s->execute([$id]);$set=$s->fetch();if(!$set||!can_access_course((int)$set['course_id'],$u)||!assignment_allows((int)$set['id'],'matching',$u))exit('Forbidden');$p=db()->prepare('SELECT * FROM matching_pairs WHERE set_id=? ORDER BY id');$p->execute([$id]);view('matching/play',['set'=>$set,'pairs'=>$p->fetchAll(),'me'=>$u]);exit;
    }

    if($action==='roulette'&&$id){
        require_role('teacher','admin'); if(!can_manage_course($id,$u))exit('Forbidden');
        if($_SERVER['REQUEST_METHOD']==='POST'){
            check_csrf(); $title=trim((string)($_POST['title']??'Рулетка'));
            if(!$title){flash('Введіть назву рулетки.');redirect('roulette/'.$id);}
            require_quiz_type_capacity($u,$id,'roulette');
            $pdo=db();$uploaded=[];$rid=0;
            try{
                $pdo->beginTransaction();
                $pdo->prepare('INSERT INTO roulette_sets(course_id,title,description) VALUES(?,?,?)')->execute([$id,$title,trim((string)($_POST['description']??''))]);
                $rid=(int)$pdo->lastInsertId();$insert=$pdo->prepare('INSERT INTO roulette_segments(roulette_id,label,image_path,weight,sort_order) VALUES(?,?,?,?,?)');
                foreach((array)($_POST['label']??[]) as $i=>$rawLabel){
                    $label=trim((string)$rawLabel);if($label==='')continue;
                    $img=upload_image('segment_image_'.$i);if($img && str_starts_with($img,'public/uploads/'))$uploaded[]=$img;
                    $imgUrl=trim((string)($_POST['segment_image_url'][$i]??''));
                    if(!$img && filter_var($imgUrl,FILTER_VALIDATE_URL) && in_array(strtolower((string)parse_url($imgUrl,PHP_URL_SCHEME)),['http','https'],true))$img=$imgUrl;
                    $weight=(float)($_POST['weight'][$i]??1);if(!is_finite($weight)||$weight<=0)$weight=1;
                    $insert->execute([$rid,$label,$img,max(0.01,$weight),(int)$i]);
                }
                if($pdo->query('SELECT COUNT(*) FROM roulette_segments WHERE roulette_id='.(int)$rid)->fetchColumn()<2)throw new RuntimeException('Добавьте минимум два элемента рулетки.');
                $pdo->commit();flash('Рулетка створена.');redirect('course/'.$id);
            }catch(Throwable $e){
                if($pdo->inTransaction())$pdo->rollBack();
                foreach(array_unique($uploaded) as $path)delete_file($path);
                quizspace_log_failure('roulette-create', $e, ['stage'=>'roulette_segments_transaction', 'task_id'=>$id]);
                flash('Не вдалося створити рулетку: '.$e->getMessage());redirect('roulette/'.$id);
            }
        }
        view('roulette/form',['courseId'=>$id,'me'=>$u,'roulette'=>null,'segments'=>[]]); exit;
    }
    if($action==='roulette-edit'&&$id){
        require_role('teacher','admin'); $s=db()->prepare('SELECT r.*,c.teacher_id FROM roulette_sets r JOIN courses c ON c.id=r.course_id WHERE r.id=?');$s->execute([$id]);$r=$s->fetch();if(!$r||!can_manage_course((int)$r['course_id'],$u))exit('Forbidden');
        if($_SERVER['REQUEST_METHOD']==='POST'){
            check_csrf();$title=trim((string)($_POST['title']??''));$description=trim((string)($_POST['description']??''));
            if($title===''){flash('Введите название рулетки.');redirect('roulette-edit/'.$id);}
            $pdo=db();$uploaded=[];$deleteAfterCommit=[];
            try{
                $pdo->beginTransaction();
                $pdo->prepare('UPDATE roulette_sets SET title=?,description=? WHERE id=?')->execute([$title,$description,$id]);
                $keep=[];$labels=(array)($_POST['label']??[]);$ids=(array)($_POST['segment_id']??[]);
                foreach($labels as $i=>$rawLabel){
                    $label=trim((string)$rawLabel);if($label==='')continue;
                    $sid=(int)($ids[$i]??0);$img=upload_image('segment_image_'.$i);if($img && str_starts_with($img,'public/uploads/'))$uploaded[]=$img;
                    $imgUrl=trim((string)($_POST['segment_image_url'][$i]??''));
                    if(!$img && filter_var($imgUrl,FILTER_VALIDATE_URL) && in_array(strtolower((string)parse_url($imgUrl,PHP_URL_SCHEME)),['http','https'],true))$img=$imgUrl;
                    $weight=(float)($_POST['weight'][$i]??1);if(!is_finite($weight)||$weight<=0)$weight=1;$weight=max(0.01,$weight);
                    if($sid>0){
                        $q=$pdo->prepare('SELECT image_path FROM roulette_segments WHERE id=? AND roulette_id=? FOR UPDATE');$q->execute([$sid,$id]);$oldImage=$q->fetchColumn();
                        if($oldImage===false)throw new RuntimeException('Один из элементов рулетки больше не существует. Обновите страницу и повторите попытку.');
                        if(!$img)$img=$oldImage;
                        if($oldImage && $oldImage!==$img)$deleteAfterCommit[]=(string)$oldImage;
                        $pdo->prepare('UPDATE roulette_segments SET label=?,image_path=?,weight=?,sort_order=? WHERE id=? AND roulette_id=?')->execute([$label,$img,$weight,(int)$i,$sid,$id]);$keep[]=$sid;
                    }else{
                        $pdo->prepare('INSERT INTO roulette_segments(roulette_id,label,image_path,weight,sort_order) VALUES(?,?,?,?,?)')->execute([$id,$label,$img,$weight,(int)$i]);$keep[]=(int)$pdo->lastInsertId();
                    }
                }
                if(count($keep)<2)throw new RuntimeException('В рулетке должно быть минимум два элемента.');
                $marks=implode(',',array_fill(0,count($keep),'?'));
                $old=$pdo->prepare("SELECT image_path FROM roulette_segments WHERE roulette_id=? AND id NOT IN ($marks)");$old->execute(array_merge([$id],$keep));foreach($old->fetchAll(PDO::FETCH_COLUMN) as $path)if($path)$deleteAfterCommit[]=(string)$path;
                $pdo->prepare("DELETE FROM roulette_segments WHERE roulette_id=? AND id NOT IN ($marks)")->execute(array_merge([$id],$keep));
                $pdo->commit();foreach(array_unique($deleteAfterCommit) as $path)delete_file($path);
                flash('Рулетка обновлена.');redirect('course/'.$r['course_id']);
            }catch(Throwable $e){
                if($pdo->inTransaction())$pdo->rollBack();foreach(array_unique($uploaded) as $path)delete_file($path);
                quizspace_log_failure('roulette-edit', $e, ['stage'=>'roulette_segments_transaction', 'task_id'=>$id]);flash('Не вдалося зберегти рулетку: '.$e->getMessage());redirect('roulette-edit/'.$id);
            }
        }
        $q=db()->prepare('SELECT * FROM roulette_segments WHERE roulette_id=? ORDER BY sort_order,id');$q->execute([$id]);view('roulette/form',['courseId'=>$r['course_id'],'me'=>$u,'roulette'=>$r,'segments'=>$q->fetchAll()]);exit;
    }
    if($action==='roulette-play'&&$id){
        $s=db()->prepare('SELECT r.*,c.id course_id FROM roulette_sets r JOIN courses c ON c.id=r.course_id WHERE r.id=?');$s->execute([$id]);$r=$s->fetch();if(!$r||!can_access_course((int)$r['course_id'],$u))exit('Forbidden');$q=db()->prepare('SELECT * FROM roulette_segments WHERE roulette_id=? ORDER BY sort_order,id');$q->execute([$id]);view('roulette/play',['roulette'=>$r,'segments'=>$q->fetchAll(),'me'=>$u]);exit;
    }

    if($action==='analytics-student'&&$id&&$nestedId){
        require_role('teacher','admin');
        $courseId=(int)$id;$studentId=(int)$nestedId;
        if(!can_manage_course($courseId,$u)){http_response_code(403);exit('Forbidden');}
        ensure_free_assignment_columns();
        ensure_code_assignment_workspace_schema();
        db()->exec("CREATE TABLE IF NOT EXISTS free_submission_files (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, submission_id BIGINT UNSIGNED NOT NULL, file_path VARCHAR(500) NOT NULL, file_name VARCHAR(255) NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_submission_files_submission(submission_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $cq=db()->prepare('SELECT * FROM courses WHERE id=?');$cq->execute([$courseId]);$course=$cq->fetch();
        $uq=db()->prepare("SELECT u.id,u.name,u.email,cm.status FROM users u JOIN course_members cm ON cm.student_id=u.id WHERE u.id=? AND cm.course_id=? AND u.role='student'");$uq->execute([$studentId,$courseId]);$student=$uq->fetch();
        if(!$course||!$student)exit('Учень або курс не знайдено');

        // All assignment records for this student, including work that has not yet been submitted.
        $assignmentQ=db()->prepare("SELECT
                a.id assignment_id,a.content_type,a.content_id,a.type legacy_assignment_type,a.material_id legacy_material_id,a.title assignment_label,a.due_at,
                CASE
                    WHEN a.content_type='free' THEN fa.title
                    WHEN a.content_type IN ('quiz','flashcards') THEN q.title
                    WHEN a.content_type='memory' THEN ms.title
                    WHEN a.content_type='matching' THEN mt.title
                    WHEN a.content_type='roulette' THEN rs.title
                    WHEN a.content_type='bank' THEN 'Банк питань → відповідь'
                    ELSE COALESCE(a.title,a.content_type)
                END material_title,
                fa.instructions,fa.answer_mode,fa.assignment_kind,
                COALESCE(w.code_language,fa.code_language) code_language,
                w.id workspace_id,w.source_code draft_source_code,w.stdin_data,w.status workspace_status,w.saved_at draft_saved_at,w.submitted_at workspace_submitted_at,
                fs.id submission_id,fs.answer_text,fs.submitted_at,fs.attachment_path,fs.attachment_name,fs.grade,fs.teacher_feedback,fs.id submission_record_id,
                a.content_id material_id
            FROM assignments a
            JOIN assignment_students ast ON ast.assignment_id=a.id
            LEFT JOIN free_assignments fa ON fa.assignment_id=a.id AND a.content_type='free'
            LEFT JOIN quizzes q ON q.id=a.content_id AND a.content_type IN ('quiz','flashcards')
            LEFT JOIN memory_sets ms ON ms.id=a.content_id AND a.content_type='memory'
            LEFT JOIN matching_sets mt ON mt.id=a.content_id AND a.content_type='matching'
            LEFT JOIN roulette_sets rs ON rs.id=a.content_id AND a.content_type='roulette'
            LEFT JOIN free_submissions fs ON fs.assignment_id=a.id AND fs.student_id=ast.student_id
            LEFT JOIN code_assignment_workspaces w ON w.assignment_id=a.id AND w.student_id=ast.student_id
            WHERE a.course_id=? AND ast.student_id=? ORDER BY a.id DESC");
        $assignmentQ->execute([$courseId,$studentId]);$studentAssignments=$assignmentQ->fetchAll();

        // Derive the displayed correct count from saved answer rows, not only the cached attempts.score field.
        $aq=db()->prepare("SELECT a.*,
                COALESCE(ra.correct_count,a.score,0) correct_count,
                COALESCE(ra.answer_count,a.total,0) answer_count,
                CASE WHEN a.type IN ('quiz','true_false','qa','fill','sentence','letters','flashcards','bank') THEN (SELECT q.title FROM quizzes q WHERE q.id=a.material_id LIMIT 1)
                     WHEN a.type IN ('memory','pairs') THEN (SELECT ms.title FROM memory_sets ms WHERE ms.id=a.material_id LIMIT 1)
                     WHEN a.type='matching' THEN (SELECT fs.title FROM matching_sets fs WHERE fs.id=a.material_id LIMIT 1)
                     ELSE CONCAT('Завдання #',a.material_id) END material_title
            FROM attempts a
            LEFT JOIN (SELECT attempt_id,SUM(CASE WHEN is_correct=1 THEN 1 ELSE 0 END) correct_count,COUNT(*) answer_count FROM result_answers GROUP BY attempt_id) ra ON ra.attempt_id=a.id
            WHERE a.course_id=? AND a.student_id=? ORDER BY a.id DESC");
        $aq->execute([$courseId,$studentId]);$attempts=$aq->fetchAll();
        $attemptsByMaterial=[];
        $untypedAttemptsByMaterial=[];
        $knownAttemptTypeValues=['quiz','true_false','truefalse','qa','fill','sentence','letters','flashcards','bank','memory','pairs','matching','roulette'];
        foreach($attempts as $attempt){
            $attemptTypeValue=trim((string)($attempt['type']??''));
            $materialKey=(int)($attempt['material_id']??0);
            $key=$attemptTypeValue.'|'.$materialKey;
            $attemptsByMaterial[$key][]=$attempt;
            // Some older game flows saved the result rows and material_id but left
            // attempts.type empty. Keep those records available for safe legacy matching.
            if($materialKey>0 && !in_array($attemptTypeValue,$knownAttemptTypeValues,true)){
                $untypedAttemptsByMaterial[$materialKey][]=$attempt;
            }
        }
        // Count how many assignments for this student/course reference each material.
        // An attempt without a type can only be attached automatically when the material
        // identifies exactly one assignment, avoiding false matches for repeated assignments.
        $assignmentIdsByMaterial=[];
        foreach($studentAssignments as $candidateAssignment){
            $candidateIds=array_unique(array_filter([
                (int)($candidateAssignment['content_id']??0),
                (int)($candidateAssignment['legacy_material_id']??0),
            ],static fn($value)=>$value>0));
            foreach($candidateIds as $candidateMaterialId){
                $assignmentIdsByMaterial[$candidateMaterialId][(int)$candidateAssignment['assignment_id']]=true;
            }
        }
        // Newer assignments use content_type/content_id. Older installations may
        // still have the original type/material_id pair populated, so support both.
        $allowedAttemptTypes=[
            'quiz'=>['quiz','true_false','truefalse','qa','fill','sentence','letters','flashcards','bank'],
            'flashcards'=>['flashcards','memory','pairs'],
            'memory'=>['memory','pairs','flashcards'],
            'matching'=>['matching'],
            'bank'=>['bank'],
            'roulette'=>['roulette'],
            'true_false'=>['true_false','truefalse','quiz'],
            'qa'=>['qa'],
            'fill'=>['fill'],
            'sentence'=>['sentence'],
            'letters'=>['letters'],
        ];
        $doneAssignments=0;$gradedAssignments=0;$performanceValues=[];
        foreach($studentAssignments as &$assignmentRow){
            $assignmentRow['attempts']=[];
            $contentType=trim((string)($assignmentRow['content_type']??''));
            $legacyType=trim((string)($assignmentRow['legacy_assignment_type']??''));
            $types=$allowedAttemptTypes[$contentType]??$allowedAttemptTypes[$legacyType]??[];
            $materialIds=array_values(array_unique(array_filter([
                (int)($assignmentRow['content_id']??0),
                (int)($assignmentRow['legacy_material_id']??0),
            ],static fn($v)=>$v>0)));
            foreach($types as $attemptType){
                foreach($materialIds as $materialId){
                    $key=$attemptType.'|'.$materialId;
                    foreach(($attemptsByMaterial[$key]??[]) as $attempt)$assignmentRow['attempts'][]=$attempt;
                }
            }
            // Recover old attempts whose type is empty/unknown using material_id,
            // but only when exactly one assignment for this student references it.
            $knownAttemptIds=[];
            foreach($assignmentRow['attempts'] as $knownAttempt)$knownAttemptIds[(int)$knownAttempt['id']]=true;
            foreach($materialIds as $materialId){
                $candidateAssignments=$assignmentIdsByMaterial[$materialId]??[];
                if(count($candidateAssignments)!==1 || !isset($candidateAssignments[(int)$assignmentRow['assignment_id']]))continue;
                foreach(($untypedAttemptsByMaterial[$materialId]??[]) as $legacyAttempt){
                    $legacyAttemptId=(int)$legacyAttempt['id'];
                    if(!isset($knownAttemptIds[$legacyAttemptId])){
                        $assignmentRow['attempts'][]=$legacyAttempt;
                        $knownAttemptIds[$legacyAttemptId]=true;
                    }
                }
            }
            // A legacy assignment may have a type not yet represented in the map.
            // In that case, match a same-material attempt only when its ID is unambiguous.
            if(!$assignmentRow['attempts']&&$materialIds&&$contentType===''&&$legacyType!==''){
                foreach($attempts as $attempt){
                    if(in_array((int)$attempt['material_id'],$materialIds,true)
                        && (string)$attempt['type']===$legacyType){
                        $assignmentRow['attempts'][]=$attempt;
                    }
                }
            }
            usort($assignmentRow['attempts'],static fn($a,$b)=>(int)$b['id']<=>(int)$a['id']);
            // Supply a display type for historical rows that have no valid type value.
            $contentTypeForDisplay=(string)($assignmentRow['content_type']??'');
            $inferredDisplayType=[
                'quiz'=>'quiz','flashcards'=>'flashcards','memory'=>'memory',
                'matching'=>'matching','bank'=>'bank','roulette'=>'roulette',
                'true_false'=>'true_false','qa'=>'qa','fill'=>'fill','sentence'=>'sentence','letters'=>'letters'
            ][$contentTypeForDisplay]??'';
            foreach($assignmentRow['attempts'] as &$displayAttempt){
                $rawDisplayType=trim((string)($displayAttempt['type']??''));
                $displayAttempt['display_type']=in_array($rawDisplayType,$knownAttemptTypeValues,true)?$rawDisplayType:$inferredDisplayType;
            }
            unset($displayAttempt);
            $latest=$assignmentRow['attempts'][0]??null;
            $assignmentRow['latest_attempt']=$latest;
            if(($assignmentRow['content_type']??'')==='free'){
                if(!empty($assignmentRow['submission_id'])){
                    $doneAssignments++;
                    if($assignmentRow['grade']!==null&&$assignmentRow['grade']!==''){$gradedAssignments++;$performanceValues[]=(float)$assignmentRow['grade'];}
                }elseif(($assignmentRow['workspace_status']??'')==='submitted'){$doneAssignments++;}
            }elseif($latest){
                $doneAssignments++;
                $den=(int)($latest['answer_count']?:$latest['total']);
                if($den>0&&!in_array((string)($latest['display_type']??$latest['type']),['memory','flashcards'],true))$performanceValues[]=round(((int)$latest['correct_count']/$den)*100,1);
            }
        }
        unset($assignmentRow);
        $filesBySubmission=[];
        $fq=db()->prepare("SELECT f.* FROM free_submission_files f JOIN free_submissions fs ON fs.id=f.submission_id JOIN assignments a ON a.id=fs.assignment_id WHERE a.course_id=? AND fs.student_id=? ORDER BY f.id");
        $fq->execute([$courseId,$studentId]);foreach($fq->fetchAll() as $fileRow)$filesBySubmission[(int)$fileRow['submission_id']][]=$fileRow;
        $averagePerformance=$performanceValues?round(array_sum($performanceValues)/count($performanceValues)):null;
        view('analytics/student',['course'=>$course,'student'=>$student,'attempts'=>$attempts,'studentAssignments'=>$studentAssignments,'filesBySubmission'=>$filesBySubmission,'doneAssignments'=>$doneAssignments,'gradedAssignments'=>$gradedAssignments,'averagePerformance'=>$averagePerformance,'me'=>$u]);exit;
    }
    if($action==='analytics-attempt'&&$id&&$nestedId&&isset($parts[3])&&ctype_digit($parts[3])){
        require_role('teacher','admin');$courseId=(int)$id;$studentId=(int)$nestedId;$attemptId=(int)$parts[3];if(!can_manage_course($courseId,$u)){http_response_code(403);exit('Forbidden');}
        $aq=db()->prepare('SELECT a.*,u.name student_name,c.title course_title FROM attempts a JOIN users u ON u.id=a.student_id JOIN courses c ON c.id=a.course_id WHERE a.id=? AND a.course_id=? AND a.student_id=?');$aq->execute([$attemptId,$courseId,$studentId]);$attempt=$aq->fetch();if(!$attempt)exit('Результат не знайдено');
        $attemptTypeValue=trim((string)($attempt['type']??''));
        $knownAttemptTypeValues=['quiz','true_false','truefalse','qa','fill','sentence','letters','flashcards','bank','memory','pairs','matching','roulette'];
        if(!in_array($attemptTypeValue,$knownAttemptTypeValues,true)){
            $inferQ=db()->prepare("SELECT a.content_type,a.type legacy_assignment_type FROM assignments a JOIN assignment_students ast ON ast.assignment_id=a.id WHERE a.course_id=? AND ast.student_id=? AND (a.content_id=? OR a.material_id=?) ORDER BY a.id DESC LIMIT 1");
            $inferQ->execute([$courseId,$studentId,(int)($attempt['material_id']??0),(int)($attempt['material_id']??0)]);
            $inferRow=$inferQ->fetch();
            $inferType=(string)($inferRow['content_type']??'');
            if($inferType==='')$inferType=(string)($inferRow['legacy_assignment_type']??'');
            $inferredTypeMap=['quiz'=>'quiz','flashcards'=>'flashcards','memory'=>'memory','matching'=>'matching','bank'=>'bank','roulette'=>'roulette','true_false'=>'true_false','qa'=>'qa','fill'=>'fill','sentence'=>'sentence','letters'=>'letters'];
            if(isset($inferredTypeMap[$inferType]))$attempt['type']=$inferredTypeMap[$inferType];
        }
        $rq=db()->prepare('SELECT prompt,given_answer,correct_answer,is_correct FROM result_answers WHERE attempt_id=? ORDER BY id');$rq->execute([$attemptId]);$answerRows=$rq->fetchAll();
        if($answerRows){$attempt['correct_count']=count(array_filter($answerRows,static fn($row)=>(int)$row['is_correct']===1));$attempt['answer_count']=count($answerRows);}else{$attempt['correct_count']=(int)($attempt['score']??0);$attempt['answer_count']=(int)($attempt['total']??0);}
        view('analytics/attempt',['attempt'=>$attempt,'answers'=>$answerRows,'courseId'=>$courseId,'studentId'=>$studentId,'me'=>$u]);exit;
    }

    if($action==='analytics'&&$id){
        require_role('teacher','admin');
        if(!can_manage_course($id,$u)) { http_response_code(403); exit('Доступ к аналитике этого курса запрещён.'); }
        $s=db()->prepare('SELECT * FROM courses WHERE id=? LIMIT 1');
        $s->execute([$id]);
        $course=$s->fetch();
        if(!$course){
            http_response_code(404);
            flash('Курс не найден или был удалён.');
            redirect($u['role']==='admin' ? 'admin/teachers' : 'teacher/courses');
        }
        $s=db()->prepare("SELECT COUNT(*) attempts,COALESCE(AVG(score/NULLIF(total,0)*100),0) avg_score FROM attempts WHERE course_id=?");$s->execute([$id]);$stats=$s->fetch() ?: ['attempts'=>0,'avg_score'=>0];
        $s=db()->prepare("SELECT u.id,u.name,COUNT(a.id) attempts,COALESCE(AVG(a.score/NULLIF(a.total,0)*100),0) avg_score FROM course_members cm JOIN users u ON u.id=cm.student_id LEFT JOIN attempts a ON a.student_id=u.id AND a.course_id=? WHERE cm.course_id=? GROUP BY u.id ORDER BY avg_score DESC");$s->execute([$id,$id]);$students=$s->fetchAll();
        $s=db()->prepare("SELECT ra.prompt,AVG(ra.is_correct)*100 success FROM result_answers ra JOIN attempts a ON a.id=ra.attempt_id WHERE a.course_id=? GROUP BY ra.prompt ORDER BY success ASC LIMIT 10");$s->execute([$id]);$hard=$s->fetchAll();
        view('analytics/course',['course'=>$course,'stats'=>$stats,'students'=>$students,'hard'=>$hard,'me'=>$u]);exit;
    }

    if($action==='course-mail' && $id){
        require_role('teacher','admin');
        if(!can_manage_course($id,$u)){http_response_code(403);exit('Forbidden');}
        $st=db()->prepare('SELECT title FROM courses WHERE id=?');$st->execute([$id]);$course=$st->fetch();if(!$course)exit('Курс не найден');
        $studentsQ=db()->prepare("SELECT u.id,u.name,u.email FROM course_members cm JOIN users u ON u.id=cm.student_id WHERE cm.course_id=? AND cm.status='active' AND u.role='student' ORDER BY u.name");$studentsQ->execute([$id]);$students=$studentsQ->fetchAll();
        if($_SERVER['REQUEST_METHOD']==='POST'){
            check_csrf();$subject=trim((string)($_POST['subject']??''));$message=trim((string)($_POST['message']??''));
            if($subject===''||$message===''){flash('Заповніть тему та текст повідомлення.');redirect('course-mail/'.$id);}
            if(count($students)>250){flash('У курсі понад 250 учнів. Для безпечної розсилки розділіть її на кілька частин.');redirect('course-mail/'.$id);}
            $sent=0;$failed=0;$body="Повідомлення від викладача в QuizSpace\nКурс: ".$course['title']."\n\n".$message;
            foreach($students as $student){if(smtp_send((string)$student['email'],$subject,$body))$sent++;else $failed++;}
            flash("Розсилку завершено. Надіслано: {$sent}; помилок: {$failed}. Перевірте SMTP та storage/mail.log, якщо є помилки.");redirect('students/'.$id);
        }
        view('students/mail',['courseId'=>$id,'course'=>$course,'students'=>$students,'me'=>$u]);exit;
    }

    if($action==='students'&&$id){
        require_role('teacher','admin');if(!can_manage_course($id,$u))exit('Forbidden');
        if($_SERVER['REQUEST_METHOD']==='POST'){check_csrf();$email=strtolower(trim($_POST['email']??''));$s=db()->prepare("SELECT id FROM users WHERE email=? AND role='student'");$s->execute([$email]);$student=$s->fetch();if($student){db()->prepare("INSERT INTO course_members(course_id,student_id,status) VALUES(?,?, 'active') ON DUPLICATE KEY UPDATE status='active'")->execute([$id,$student['id']]);flash('Ученик добавлен.');}else flash('Ученик не найден.');redirect('students/'.$id);}
        $s=db()->prepare("SELECT u.*,cm.status FROM course_members cm JOIN users u ON u.id=cm.student_id WHERE cm.course_id=? ORDER BY u.name");$s->execute([$id]);view('students/course',['courseId'=>$id,'students'=>$s->fetchAll(),'me'=>$u]);exit;
    }


    /* ---------- Sentence Builder: standalone named quiz ---------- */
    if($action==='sentence-create'){
        require_role('teacher','admin');$courseId=$id;if(!$courseId||!can_manage_course($courseId,$u))exit('Forbidden');
        if($_SERVER['REQUEST_METHOD']==='POST'){
            check_csrf();$title=trim($_POST['quiz_title']??'');$prompts=$_POST['prompt']??[];$corrects=$_POST['correct_sentence']??[];
            if(!is_array($prompts))$prompts=[$prompts];if(!is_array($corrects))$corrects=[$corrects];
            if($title===''){flash('Введите тему/название интерактивного квиза.');redirect('sentence-create/'.$courseId);}
            $valid=[];$max=max(count($prompts),count($corrects));
            for($i=0;$i<$max;$i++){ $p=trim((string)($prompts[$i]??''));$c=trim((string)($corrects[$i]??'')); if($c!=='')$valid[]=[$p,$c,$i]; }
            if(!$valid){flash('Добавьте хотя бы одно предложение.');redirect('sentence-create/'.$courseId);}
            db()->beginTransaction();
            try{
                require_quiz_type_capacity($u,$courseId,'sentence');
                ensure_interaction_settings_schema();$sSettingsJson=!empty($_POST['interaction_settings_present'])?json_encode(qs_extract_interaction_settings_from_post($_POST,'sentence'),JSON_UNESCAPED_UNICODE):null;db()->prepare("INSERT INTO quizzes(course_id,title,description,quiz_type,interaction_settings_json) VALUES(?,?,?,'sentence',?)")->execute([$courseId,$title,'Интерактивный квиз — слова в разброс',$sSettingsJson]);$qid=(int)db()->lastInsertId();
                foreach($valid as $i=>$row){
                    $audio=null;
                    if(false && isset($_FILES['audio_file']['name'][$i])&&($_FILES['audio_file']['error'][$i]??99)===UPLOAD_ERR_OK){
                        $_FILES['_audio_one']=['name'=>$_FILES['audio_file']['name'][$i],'type'=>$_FILES['audio_file']['type'][$i],'tmp_name'=>$_FILES['audio_file']['tmp_name'][$i],'error'=>$_FILES['audio_file']['error'][$i],'size'=>$_FILES['audio_file']['size'][$i]];
                        $audio=upload_audio('_audio_one');
                    }
                    $audio=null;
                    db()->prepare('INSERT INTO sentence_builder_items(quiz_id,prompt,correct_sentence,audio_url,sort_order,image_path) VALUES(?,?,?,?,?,?)')->execute([$qid,$row[0],$row[1],$audio,$i,upload_image('sentence_image_'.$row[2])]);
                    $sid=(int)db()->lastInsertId();$wi=0;foreach(preg_split('/\s+/',trim($row[1])) as $word)if($word!=='')db()->prepare('INSERT INTO sentence_builder_words(item_id,word_text,word_order) VALUES(?,?,?)')->execute([$sid,$word,$wi++]);
                }
                db()->commit();
            }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
            flash('Интерактивный квиз создан.');redirect('course/'.$courseId);
        }
        view('special/sentence-form',['courseId'=>$courseId,'items'=>[],'me'=>$u]);exit;
    }
    if($action==='sentence-quiz-edit'&&$id){
        require_role('teacher','admin');
        $q=db()->prepare("SELECT * FROM quizzes WHERE id=? AND quiz_type='sentence'");$q->execute([$id]);$quiz=$q->fetch();if(!$quiz)exit('Квиз не найден');if(!can_manage_course((int)$quiz['course_id'],$u))exit('Forbidden');
        if($_SERVER['REQUEST_METHOD']==='POST'){
            check_csrf();$title=trim($_POST['quiz_title']??'');$prompts=$_POST['prompt']??[];$corrects=$_POST['correct_sentence']??[];$ids=$_POST['item_id']??[];
            foreach(['prompts','corrects','ids'] as $v)if(!is_array($$v))$$v=[$$v];
            if($title===''){flash('Введите название квиза.');redirect('sentence-quiz-edit/'.$id);}
            $keep=[];$replacedImages=[];$oldSentenceImages=[];$curImg=db()->prepare('SELECT id,image_path FROM sentence_builder_items WHERE quiz_id=?');$curImg->execute([$id]);foreach($curImg->fetchAll() as $r)$oldSentenceImages[(int)$r['id']]=trim((string)($r['image_path']??''));
            db()->beginTransaction();
            try{
                ensure_interaction_settings_schema();
                $sSettingsJson=!empty($_POST['interaction_settings_present'])?json_encode(qs_extract_interaction_settings_from_post($_POST,'sentence'),JSON_UNESCAPED_UNICODE):null;
                if($sSettingsJson!==null)db()->prepare('UPDATE quizzes SET title=?,interaction_settings_json=? WHERE id=?')->execute([$title,$sSettingsJson,$id]);
                else db()->prepare('UPDATE quizzes SET title=? WHERE id=?')->execute([$title,$id]);
                $n=max(count($prompts),count($corrects));
                for($i=0;$i<$n;$i++){
                    $p=trim((string)($prompts[$i]??''));$c=trim((string)($corrects[$i]??''));if($c==='')continue;
                    $sid=(int)($ids[$i]??0);
                    $newImage=upload_image('sentence_image_'.$i);
                    if($sid){db()->prepare('UPDATE sentence_builder_items SET prompt=?,correct_sentence=?,sort_order=?,image_path=COALESCE(?,image_path) WHERE id=? AND quiz_id=?')->execute([$p,$c,$i,$newImage,$sid,$id]);if($newImage&&($oldSentenceImages[$sid]??'')!=='')$replacedImages[]=$oldSentenceImages[$sid];}
                    else{db()->prepare('INSERT INTO sentence_builder_items(quiz_id,prompt,correct_sentence,sort_order,image_path) VALUES(?,?,?,?,?)')->execute([$id,$p,$c,$i,$newImage]);$sid=(int)db()->lastInsertId();}
                    db()->prepare('DELETE FROM sentence_builder_words WHERE item_id=?')->execute([$sid]);
                    $wi=0;foreach(preg_split('/\s+/',trim($c)) as $word)if($word!=='')db()->prepare('INSERT INTO sentence_builder_words(item_id,word_text,word_order) VALUES(?,?,?)')->execute([$sid,$word,$wi++]);
                    $keep[]=$sid;
                }
                $removedImages=collect_unkept_image_paths('sentence_builder_items','quiz_id',$id,$keep);
                /* Remove child word rows first so no orphans stay behind. */
                if($keep){$marks=implode(',',array_fill(0,count($keep),'?'));db()->prepare("DELETE FROM sentence_builder_words WHERE item_id IN (SELECT id FROM sentence_builder_items WHERE quiz_id=? AND id NOT IN ($marks))")->execute(array_merge([$id],$keep));db()->prepare("DELETE FROM sentence_builder_items WHERE quiz_id=? AND id NOT IN ($marks)")->execute(array_merge([$id],$keep));}
                else {db()->prepare('DELETE FROM sentence_builder_words WHERE item_id IN (SELECT id FROM sentence_builder_items WHERE quiz_id=?)')->execute([$id]);db()->prepare('DELETE FROM sentence_builder_items WHERE quiz_id=?')->execute([$id]);}
                db()->commit();
            }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
            foreach(array_merge($replacedImages,$removedImages) as $oldPath) delete_file($oldPath);
            flash('Квиз обновлён.');redirect('course/'.$quiz['course_id']);
        }
        $q=db()->prepare('SELECT * FROM sentence_builder_items WHERE quiz_id=? ORDER BY sort_order,id');$q->execute([$id]);
        view('special/sentence-quiz-edit',['quiz'=>$quiz,'items'=>$q->fetchAll(),'me'=>$u]);exit;
    }

    if($action==='sentence-edit'&&$id){
        require_role('teacher','admin');$q=db()->prepare('SELECT s.*,q.course_id,q.title quiz_title FROM sentence_builder_items s JOIN quizzes q ON q.id=s.quiz_id WHERE s.id=?');$q->execute([$id]);$item=$q->fetch();if(!$item)exit('Задание не найдено');if(!can_manage_course((int)$item['course_id'],$u))exit('Forbidden');
        if($_SERVER['REQUEST_METHOD']==='POST'){check_csrf();$p=trim($_POST['prompt']??'');$c=trim($_POST['correct_sentence']??'');$aud=trim($_POST['audio_url']??'');$up=upload_audio('audio_file');if($up)$aud=$up;if($c===''){flash('Введите правильное предложение.');redirect('sentence-edit/'.$id);}$newImage=upload_image('image');db()->prepare('UPDATE sentence_builder_items SET prompt=?,correct_sentence=?,audio_url=?,image_path=COALESCE(?,image_path) WHERE id=?')->execute([$p,$c,$aud?:null,$newImage,$id]);if($newImage&&!empty($item['image_path']))delete_file($item['image_path']);db()->prepare('DELETE FROM sentence_builder_words WHERE item_id=?')->execute([$id]);$wi=0;foreach(preg_split('/\s+/',trim($c)) as $word)if($word!=='')db()->prepare('INSERT INTO sentence_builder_words(item_id,word_text,word_order) VALUES(?,?,?)')->execute([$id,$word,$wi++]);flash('Сохранено.');redirect('course/'.$item['course_id']);}
        view('special/sentence-edit',['item'=>$item,'me'=>$u]);exit;
    }
    if($action==='sentence-play'&&$id){
        $q=db()->prepare('SELECT s.*,q.course_id,q.title quiz_title,q.interaction_settings_json FROM sentence_builder_items s JOIN quizzes q ON q.id=s.quiz_id WHERE s.id=?');$q->execute([$id]);$item=$q->fetch();if(!$item)exit('Задание не найдено');if(!can_access_course((int)$item['course_id'],$u)||!assignment_allows((int)$item['quiz_id'],'quiz',$u))exit('Forbidden');$sSettings=qs_interaction_settings_for_row($item,'sentence');$w=db()->prepare('SELECT word_text FROM sentence_builder_words WHERE item_id=? ORDER BY '.(!empty($sSettings['shuffle_on_start'])?'RAND()':'word_order,id'));$w->execute([$id]);view('special/sentence-play',['item'=>$item,'words'=>$w->fetchAll(),'me'=>$u]);exit;
    }

    /* ---------- Letter Scramble: build a word or phrase from shuffled letters ---------- */
    if($action==='letters-create'){
        require_role('teacher','admin');$courseId=$id;if(!$courseId||!can_manage_course($courseId,$u))exit('Forbidden');ensure_letter_builder_schema();
        if($_SERVER['REQUEST_METHOD']==='POST'){
            check_csrf();$title=trim((string)($_POST['quiz_title']??''));$prompts=$_POST['prompt']??[];$answers=$_POST['correct_answer']??[];$imageUrls=$_POST['image_url']??[];
            $answerIdsAll=$_POST['answer_id']??[];
            $answerImageUrls=$_POST['answer_image_url']??[];
            $answerImageClear=$_POST['answer_image_clear']??[];
            $savedAnswerIds=[];
            foreach(['prompts','answers','imageUrls'] as $v)if(!is_array($$v))$$v=[$$v];
            if($title===''){flash('Введіть назву квізу.');redirect('letters-create/'.$courseId);}
            try{require_quiz_type_capacity($u,$courseId,'letters');}catch(Throwable $e){flash($e->getMessage());redirect('letters-create/'.$courseId);}
            $valid=[];$uploadedImages=[];$n=max(count($prompts),count($answers));
            try{
                for($i=0;$i<$n;$i++){
                    $prompt=trim((string)($prompts[$i]??''));$answer=trim((string)($answers[$i]??''));$answer=preg_replace('/[\\p{Z}\\s]+/u',' ',$answer)??$answer;$answer=trim($answer);if($answer==='')continue;
                    $image=upload_image('letter_image_'.$i);if($image)$uploadedImages[]=$image;$imageUrl=trim((string)($imageUrls[$i]??''));
                    if(!$image&&preg_match('~^https?://~i',$imageUrl))$image=$imageUrl;
                    $valid[]=[$prompt,$answer,$image];
                }
            }catch(Throwable $e){foreach($uploadedImages as $file)delete_file($file);throw $e;}
            if(!$valid){foreach($uploadedImages as $file)delete_file($file);flash('Додайте хоча б одне слово або словосполучення.');redirect('letters-create/'.$courseId);}
            db()->beginTransaction();
            try{
                require_quiz_type_capacity($u,$courseId,'letters');
                ensure_interaction_settings_schema();$lSettingsJson=!empty($_POST['interaction_settings_present'])?json_encode(qs_extract_interaction_settings_from_post($_POST,'letters'),JSON_UNESCAPED_UNICODE):null;db()->prepare("INSERT INTO quizzes(course_id,title,description,quiz_type,interaction_settings_json) VALUES(?,?,?,'letters',?)")->execute([$courseId,$title,'Інтерактивний квиз — збери слово',$lSettingsJson]);$qid=(int)db()->lastInsertId();
                $st=db()->prepare('INSERT INTO letter_builder_items(quiz_id,prompt,correct_answer,image_path,sort_order) VALUES(?,?,?,?,?)');
                foreach($valid as $i=>$row)$st->execute([$qid,$row[0],$row[1],$row[2],$i]);
                db()->commit();flash('Квіз «Збери слово» створено.');redirect('course/'.$courseId);
            }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();foreach($uploadedImages as $file)delete_file($file);throw $e;}
        }
        view('special/letters-form',['courseId'=>$courseId,'items'=>[],'me'=>$u]);exit;
    }

    if($action==='letters-quiz-edit'&&$id){
        require_role('teacher','admin');ensure_letter_builder_schema();
        $q=db()->prepare("SELECT * FROM quizzes WHERE id=? AND quiz_type='letters'");$q->execute([$id]);$quiz=$q->fetch();if(!$quiz)exit('Квиз не найден');if(!can_manage_course((int)$quiz['course_id'],$u))exit('Forbidden');
        if($_SERVER['REQUEST_METHOD']==='POST'){
            check_csrf();$title=trim((string)($_POST['quiz_title']??''));$prompts=$_POST['prompt']??[];$answers=$_POST['correct_answer']??[];$ids=$_POST['item_id']??[];$oldImages=$_POST['existing_image']??[];$imageUrls=$_POST['image_url']??[];
            $answerIdsAll=$_POST['answer_id']??[];
            $answerImageUrls=$_POST['answer_image_url']??[];
            $answerImageClear=$_POST['answer_image_clear']??[];
            $savedAnswerIds=[];$removeImages=$_POST['remove_image']??[];
            foreach(['prompts','answers','ids','oldImages','imageUrls','removeImages'] as $v)if(!is_array($$v))$$v=[$$v];
            if($title===''){flash('Введіть назву квізу.');redirect('letters-quiz-edit/'.$id);}
            $hasAnswer=false;foreach((array)$answers as $candidate){$candidate=preg_replace('/[\\p{Z}\\s]+/u',' ',(string)$candidate)??(string)$candidate;if(trim($candidate)!==''){$hasAnswer=true;break;}}
            if(!$hasAnswer){flash('Залиште хоча б одне слово або словосполучення.');redirect('letters-quiz-edit/'.$id);}
            $keep=[];$replacedImages=[];$uploadedImages=[];db()->beginTransaction();
            try{
                ensure_interaction_settings_schema();
                $lSettingsJson=!empty($_POST['interaction_settings_present'])?json_encode(qs_extract_interaction_settings_from_post($_POST,'letters'),JSON_UNESCAPED_UNICODE):null;
                if($lSettingsJson!==null)db()->prepare('UPDATE quizzes SET title=?,interaction_settings_json=? WHERE id=?')->execute([$title,$lSettingsJson,$id]);
                else db()->prepare('UPDATE quizzes SET title=? WHERE id=?')->execute([$title,$id]);
                $n=max(count($prompts),count($answers));
                for($i=0;$i<$n;$i++){
                    $prompt=trim((string)($prompts[$i]??''));$answer=trim((string)($answers[$i]??''));$answer=preg_replace('/[\\p{Z}\\s]+/u',' ',$answer)??$answer;$answer=trim($answer);if($answer==='')continue;
                    $itemId=(int)($ids[$i]??0);$oldImage=trim((string)($oldImages[$i]??''));
                    $image=upload_image('letter_image_'.$i);if($image)$uploadedImages[]=$image;$imageUrl=trim((string)($imageUrls[$i]??''));
                    if(!$image&&preg_match('~^https?://~i',$imageUrl))$image=$imageUrl;
                    if(!$image)$image=(($removeImages[$i]??'')==='1')?null:($oldImage?:null);
                    if($itemId){
                        db()->prepare('UPDATE letter_builder_items SET prompt=?,correct_answer=?,image_path=?,sort_order=? WHERE id=? AND quiz_id=?')->execute([$prompt,$answer,$image,$i,$itemId,$id]);
                        if($oldImage&&$oldImage!==$image)$replacedImages[]=$oldImage;
                    }else{
                        db()->prepare('INSERT INTO letter_builder_items(quiz_id,prompt,correct_answer,image_path,sort_order) VALUES(?,?,?,?,?)')->execute([$id,$prompt,$answer,$image,$i]);$itemId=(int)db()->lastInsertId();
                    }
                    $keep[]=$itemId;
                }
                if($keep){$marks=implode(',',array_fill(0,count($keep),'?'));$removedQ=db()->prepare("SELECT image_path FROM letter_builder_items WHERE quiz_id=? AND id NOT IN ($marks)");$removedQ->execute(array_merge([$id],$keep));foreach($removedQ->fetchAll() as $r)if(!empty($r['image_path']))$replacedImages[]=$r['image_path'];db()->prepare("DELETE FROM letter_builder_items WHERE quiz_id=? AND id NOT IN ($marks)")->execute(array_merge([$id],$keep));}
                else{$removedQ=db()->prepare('SELECT image_path FROM letter_builder_items WHERE quiz_id=?');$removedQ->execute([$id]);foreach($removedQ->fetchAll() as $r)if(!empty($r['image_path']))$replacedImages[]=$r['image_path'];db()->prepare('DELETE FROM letter_builder_items WHERE quiz_id=?')->execute([$id]);}
                db()->commit();foreach(array_unique($replacedImages) as $oldImage)delete_file($oldImage);
                flash('Квіз «Збери слово» оновлено.');redirect('course/'.$quiz['course_id']);
            }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();foreach($uploadedImages as $file)delete_file($file);throw $e;}
        }
        $q=db()->prepare('SELECT * FROM letter_builder_items WHERE quiz_id=? ORDER BY sort_order,id');$q->execute([$id]);
        view('special/letters-form',['courseId'=>$quiz['course_id'],'quiz'=>$quiz,'items'=>$q->fetchAll(),'editId'=>$id,'me'=>$u]);exit;
    }

    if($action==='letters-quiz-play'&&$id){
        ensure_letter_builder_schema();$q=db()->prepare("SELECT * FROM quizzes WHERE id=? AND quiz_type='letters'");$q->execute([$id]);$quiz=$q->fetch();if(!$quiz)exit('Квиз не найден');
        if(!can_access_course((int)$quiz['course_id'],$u)||!assignment_allows((int)$quiz['id'],'quiz',$u))exit('Forbidden');
        $q=db()->prepare('SELECT * FROM letter_builder_items WHERE quiz_id=? ORDER BY sort_order,id');$q->execute([$id]);$items=$q->fetchAll();
        $lSettings=qs_interaction_settings_for_row($quiz,'letters');
        foreach($items as &$item){$matched=preg_match_all('/\\X/u',(string)$item['correct_answer'],$charMatches);$chars=($matched!==false&&isset($charMatches[0]))?$charMatches[0]:[];if(!empty($lSettings['shuffle_on_start'])&&count($chars)>1)shuffle($chars);$item['scrambled_letters']=$chars;}unset($item);
        view('special/letters-play',['quiz'=>$quiz,'items'=>$items,'me'=>$u]);exit;
    }

    if($action==='flashcard-quiz-edit'&&$id){
        require_role('teacher','admin');ensure_flashcard_audio_schema();
        $q=db()->prepare("SELECT * FROM quizzes WHERE id=? AND quiz_type='flashcards'");$q->execute([$id]);$quiz=$q->fetch();if(!$quiz)exit('Квиз не найден');
        if(!can_manage_course((int)$quiz['course_id'],$u))exit('Forbidden');
        if($_SERVER['REQUEST_METHOD']==='POST'){
            check_csrf();$title=trim($_POST['title']??'');$front=$_POST['front']??[];$back=$_POST['back']??[];$keys=$_POST['card_key']??[];$ids=$_POST['flashcard_id']??[];$fUrls=$_POST['front_audio_url']??[];$bUrls=$_POST['back_audio_url']??[];
            if($title===''){flash('Введите название квиза.');redirect('flashcard-quiz-edit/'.$id);}
            foreach(['front','back','keys','ids','fUrls','bUrls'] as $vn){if(!is_array($$vn))$$vn=[$$vn];}
            $valid=[];$n=max(count($front),count($back));
            for($i=0;$i<$n;$i++){
                $key=(int)($keys[$i]??$i);$a=trim((string)($front[$i]??''));$b=trim((string)($back[$i]??''));$fid=(int)($ids[$i]??0);
                $old=null;if($fid){$ck=db()->prepare('SELECT * FROM flashcards WHERE id=? AND quiz_id=?');$ck->execute([$fid,$id]);$old=$ck->fetch()?:null;}
                $fi=upload_image('front_image_'.$key);$bi=upload_image('back_image_'.$key);$fiu=trim((string)($_POST['front_image_url'][$key]??''));$biu=trim((string)($_POST['back_image_url'][$key]??''));if(!$fi&&preg_match('~^https://~i',$fiu))$fi=$fiu;if(!$bi&&preg_match('~^https://~i',$biu))$bi=$biu;$fa=upload_audio('front_audio_'.$key);$ba=upload_audio('back_audio_'.$key);
                $fi=$fi?:trim((string)($_POST['existing_front_image'][$i]??($old['front_image_path']??'')));$bi=$bi?:trim((string)($_POST['existing_back_image'][$i]??($old['back_image_path']??'')));$fa=$fa?:trim((string)($fUrls[$i]??''));$ba=$ba?:trim((string)($bUrls[$i]??''));
                if($fa==='')$fa=trim((string)($_POST['existing_front_audio'][$i]??($old['front_audio_path']??'')));if($ba==='')$ba=trim((string)($_POST['existing_back_audio'][$i]??($old['back_audio_path']??'')));
                if($a!==''||$b!==''||$fi||$bi||$fa||$ba)$valid[]=['id'=>$old?(int)$old['id']:0,'front'=>$a,'back'=>$b,'fi'=>$fi?:null,'bi'=>$bi?:null,'fa'=>$fa?:null,'ba'=>$ba?:null];
            }
            if(count($valid)<2){flash('Добавьте минимум 2 карточки.');redirect('flashcard-quiz-edit/'.$id);}
            db()->beginTransaction();
            try{
                db()->prepare('UPDATE quizzes SET title=? WHERE id=?')->execute([$title,$id]);$keep=[];
                foreach($valid as $r){
                    if($r['id']){db()->prepare('UPDATE flashcards SET front_text=?,back_text=?,front_image_path=?,back_image_path=?,front_audio_path=?,back_audio_path=? WHERE id=? AND quiz_id=?')->execute([$r['front'],$r['back'],$r['fi'],$r['bi'],$r['fa'],$r['ba'],$r['id'],$id]);$cardId=$r['id'];}
                    else{db()->prepare('INSERT INTO flashcards(course_id,quiz_id,front_text,back_text,front_image_path,back_image_path,front_audio_path,back_audio_path) VALUES(?,?,?,?,?,?,?,?)')->execute([$quiz['course_id'],$id,$r['front'],$r['back'],$r['fi'],$r['bi'],$r['fa'],$r['ba']]);$cardId=(int)db()->lastInsertId();}
                    $keep[]=$cardId;
                }
                $marks=implode(',',array_fill(0,count($keep),'?'));db()->prepare("DELETE FROM flashcards WHERE quiz_id=? AND id NOT IN ($marks)")->execute(array_merge([$id],$keep));
                db()->commit();flash('Квиз обновлён.');redirect('course/'.$quiz['course_id']);
            }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
        }
        $s=db()->prepare('SELECT * FROM flashcards WHERE quiz_id=? ORDER BY id');$s->execute([$id]);$existingCards=$s->fetchAll();
        view('special/flashcard-quiz-form',['courseId'=>$quiz['course_id'],'quiz'=>$quiz,'editId'=>$id,'existingCards'=>$existingCards,'me'=>$u]);exit;
    }

    if($action==='flashcard-quiz-play'&&$id){
        ensure_flashcard_audio_schema();
        $q=db()->prepare("SELECT * FROM quizzes WHERE id=? AND quiz_type='flashcards'");$q->execute([$id]);$g=$q->fetch();if(!$g)exit('Квиз не найден');if(!can_access_course((int)$g['course_id'],$u)||!assignment_allows((int)$g['id'],'quiz',$u))exit('Forbidden');
        $s=db()->prepare('SELECT * FROM flashcards WHERE quiz_id=? ORDER BY id');$s->execute([$id]);view('special/flashcard-quiz-play',['quiz'=>$g,'cards'=>$s->fetchAll(),'me'=>$u]);exit;
    }

    if($action==='game-quiz'&&$id){
        $q=db()->prepare("SELECT * FROM quizzes WHERE id=? AND quiz_type IN ('sentence','fill')");$q->execute([$id]);$g=$q->fetch();if(!$g)exit('Квиз не найден');
        if(!can_access_course((int)$g['course_id'],$u)||!assignment_allows((int)$g['id'],'quiz',$u))exit('Forbidden');
        if($g['quiz_type']==='fill'){
            $s=db()->prepare('SELECT * FROM fill_blank_items WHERE quiz_id=? ORDER BY sort_order,id');$s->execute([$id]);$items=$s->fetchAll();
            $fSettings=qs_interaction_settings_for_row($g,'fill');foreach($items as &$it){$o=db()->prepare('SELECT * FROM fill_blank_options WHERE item_id=? ORDER BY sort_order,id');$o->execute([$it['id']]);$it['options']=$o->fetchAll();if(!empty($fSettings['shuffle_on_start']))shuffle($it['options']);}
            view('special/fill-quiz-play',['quiz'=>$g,'items'=>$items,'me'=>$u]);exit;
        }
        $s=db()->prepare('SELECT * FROM sentence_builder_items WHERE quiz_id=? ORDER BY sort_order,id');$s->execute([$id]);$items=$s->fetchAll();
        foreach($items as &$it){$w=db()->prepare('SELECT word_text FROM sentence_builder_words WHERE item_id=? ORDER BY word_order,id');$w->execute([$it['id']]);$it['words']=$w->fetchAll();}
        view('special/sentence-quiz-play',['quiz'=>$g,'items'=>$items,'me'=>$u]);exit;
    }

    /* ---------- Fill in the Blank: standalone named quiz ---------- */
    if($action==='fill-create'){
        require_role('teacher','admin');$courseId=$id;if(!$courseId||!can_manage_course($courseId,$u))exit('Forbidden');
        if($_SERVER['REQUEST_METHOD']==='POST'){
            check_csrf();$title=trim($_POST['quiz_title']??'');$templates=$_POST['sentence_template']??[];$corrects=$_POST['correct_answer']??[];$urls=$_POST['audio_url']??[];$opts=$_POST['options']??[];$modes=$_POST['answer_mode']??[];
            foreach(['templates','corrects','urls','opts','modes'] as $vn){if(!is_array($$vn))$$vn=[$$vn];}
            if($title===''){flash('Введите тему/название интерактивного квиза.');redirect('fill-create/'.$courseId);}
            $valid=[];$max=max(count($templates),count($corrects));
            for($i=0;$i<$max;$i++){ $st=trim((string)($templates[$i]??''));$ca=trim((string)($corrects[$i]??''));$oo=$opts[$i]??[];if(!is_array($oo))$oo=[$oo];$oo=array_values(array_filter(array_map(fn($v)=>trim((string)$v),$oo),fn($v)=>$v!==''));$mode=in_array((string)($modes[$i]??'choice'),['choice','drag','type'],true)?(string)$modes[$i]:'choice';if($st!==''&&$ca!==''&&strpos($st,'___')!==false){if(!$oo)$mode='type';$valid[]=[$st,$ca,$oo,trim((string)($urls[$i]??'')),$mode,$i];} }
            if(!$valid){flash('Добавьте хотя бы одно предложение с меткой ___ (место пропуска) и правильным ответом. Варианты-подсказки необязательны.');redirect('fill-create/'.$courseId);}
            db()->beginTransaction();
            try{
                require_quiz_type_capacity($u,$courseId,'fill');
                ensure_interaction_settings_schema();$fSettingsJson=!empty($_POST['interaction_settings_present'])?json_encode(qs_extract_interaction_settings_from_post($_POST,'fill'),JSON_UNESCAPED_UNICODE):null;db()->prepare("INSERT INTO quizzes(course_id,title,description,quiz_type,interaction_settings_json) VALUES(?,?,?,'fill',?)")->execute([$courseId,$title,'Интерактивный квиз — вставка слова',$fSettingsJson]);$qid=(int)db()->lastInsertId();
                foreach($valid as $i=>$row){
                    $audio=null;
                    if(false && isset($_FILES['audio_file']['name'][$i])&&($_FILES['audio_file']['error'][$i]??99)===UPLOAD_ERR_OK){
                        $_FILES['_audio_one']=['name'=>$_FILES['audio_file']['name'][$i],'type'=>$_FILES['audio_file']['type'][$i],'tmp_name'=>$_FILES['audio_file']['tmp_name'][$i],'error'=>$_FILES['audio_file']['error'][$i],'size'=>$_FILES['audio_file']['size'][$i]];
                        $audio=upload_audio('_audio_one');
                    }
                    $audio=$audio?:($row[3]!==''?$row[3]:null);
                    db()->prepare('INSERT INTO fill_blank_items(quiz_id,sentence_template,correct_answer,audio_url,answer_mode,sort_order,image_path) VALUES(?,?,?,?,?,?,?)')->execute([$qid,$row[0],$row[1],$audio,$row[4],$i,upload_image('fill_image_'.$row[5])]);$fid=(int)db()->lastInsertId();
                    foreach($row[2] as $j=>$o)db()->prepare('INSERT INTO fill_blank_options(item_id,option_text,is_correct,sort_order) VALUES(?,?,?,?)')->execute([$fid,$o,strtolower($o)===strtolower($row[1])?1:0,$j]);
                }
                db()->commit();
            }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
            flash('Интерактивный квиз создан.');redirect('course/'.$courseId);
        }
        view('special/fill-form',['courseId'=>$courseId,'items'=>[],'me'=>$u]);exit;
    }
    if($action==='fill-quiz-edit'&&$id){
        require_role('teacher','admin');
        $q=db()->prepare('SELECT * FROM quizzes WHERE id=? AND quiz_type="fill"');$q->execute([$id]);$quiz=$q->fetch();if(!$quiz)exit('Квиз не найден');
        if(!can_manage_course((int)$quiz['course_id'],$u))exit('Forbidden');
        if($_SERVER['REQUEST_METHOD']==='POST'){
            check_csrf();
            $title=trim($_POST['quiz_title']??'');$items=$_POST['items']??[];
            if($title===''){flash('Введите название квиза.');redirect('fill-quiz-edit/'.$id);}
            if(!is_array($items))$items=[];
            ensure_interaction_settings_schema();
            $fSettingsJson=!empty($_POST['interaction_settings_present'])?json_encode(qs_extract_interaction_settings_from_post($_POST,'fill'),JSON_UNESCAPED_UNICODE):null;
            if($fSettingsJson!==null)db()->prepare('UPDATE quizzes SET title=?,interaction_settings_json=? WHERE id=?')->execute([$title,$fSettingsJson,$id]);
            else db()->prepare('UPDATE quizzes SET title=? WHERE id=?')->execute([$title,$id]);
            $oldFillImages=[];$curImg=db()->prepare('SELECT id,image_path FROM fill_blank_items WHERE quiz_id=?');$curImg->execute([$id]);foreach($curImg->fetchAll() as $r)$oldFillImages[(int)$r['id']]=trim((string)($r['image_path']??''));
            $replacedImages=[];
            $keep=[];$sort=0;
            foreach($items as $ii=>$item){
                $fid=(int)($item['id']??0);$st=trim((string)($item['sentence_template']??''));$ca=trim((string)($item['correct_answer']??''));$mode=in_array(($item['answer_mode']??'choice'),['choice','drag','type'],true)?$item['answer_mode']:'choice';
                $ops=$item['options']??[];if(!is_array($ops))$ops=[];$ops=array_values(array_filter(array_map('trim',$ops),fn($x)=>$x!==''));
                if($st===''||$ca==='')continue;if(!$ops)$mode='type';
                $newImage=upload_image('fill_image_'.$ii);
                if($fid){db()->prepare('UPDATE fill_blank_items SET sentence_template=?,correct_answer=?,answer_mode=?,sort_order=?,image_path=COALESCE(?,image_path) WHERE id=? AND quiz_id=?')->execute([$st,$ca,$mode,$sort,$newImage,$fid,$id]);$itemId=$fid;if($newImage&&($oldFillImages[$fid]??'')!=='')$replacedImages[]=$oldFillImages[$fid];}
                else{db()->prepare('INSERT INTO fill_blank_items(quiz_id,sentence_template,correct_answer,answer_mode,sort_order,image_path) VALUES(?,?,?,?,?,?)')->execute([$id,$st,$ca,$mode,$sort,$newImage]);$itemId=(int)db()->lastInsertId();}
                db()->prepare('DELETE FROM fill_blank_options WHERE item_id=?')->execute([$itemId]);
                foreach($ops as $oi=>$op)db()->prepare('INSERT INTO fill_blank_options(item_id,option_text,is_correct,sort_order) VALUES(?,?,?,?)')->execute([$itemId,$op,strtolower($op)===strtolower($ca)?1:0,$oi]);
                $keep[]=$itemId;$sort++;
            }
            $removedImages=collect_unkept_image_paths('fill_blank_items','quiz_id',$id,$keep);
            /* Remove child option rows first so no orphans stay behind. */
            if(count($keep)>0){$in=implode(',',array_fill(0,count($keep),'?'));db()->prepare("DELETE FROM fill_blank_options WHERE item_id IN (SELECT id FROM fill_blank_items WHERE quiz_id=? AND id NOT IN ($in))")->execute(array_merge([$id],$keep));db()->prepare("DELETE FROM fill_blank_items WHERE quiz_id=? AND id NOT IN ($in)")->execute(array_merge([$id],$keep));}
            else {db()->prepare('DELETE FROM fill_blank_options WHERE item_id IN (SELECT id FROM fill_blank_items WHERE quiz_id=?)')->execute([$id]);db()->prepare('DELETE FROM fill_blank_items WHERE quiz_id=?')->execute([$id]);}
            foreach(array_merge($replacedImages,$removedImages) as $oldPath) delete_file($oldPath);
            flash('Квиз сохранён.');redirect('course/'.$quiz['course_id']);
        }
        $q=db()->prepare('SELECT * FROM fill_blank_items WHERE quiz_id=? ORDER BY sort_order,id');$q->execute([$id]);$items=$q->fetchAll();
        foreach($items as &$it){$o=db()->prepare('SELECT * FROM fill_blank_options WHERE item_id=? ORDER BY sort_order,id');$o->execute([$it['id']]);$it['options']=$o->fetchAll();}
        view('special/fill-quiz-edit',['quiz'=>$quiz,'items'=>$items,'me'=>$u]);exit;
    }

    if($action==='fill-edit'&&$id){
        require_role('teacher','admin');$q=db()->prepare('SELECT f.*,q.course_id,q.title quiz_title FROM fill_blank_items f JOIN quizzes q ON q.id=f.quiz_id WHERE f.id=?');$q->execute([$id]);$item=$q->fetch();if(!$item)exit('Задание не найдено');if(!can_manage_course((int)$item['course_id'],$u))exit('Forbidden');
        if($_SERVER['REQUEST_METHOD']==='POST'){check_csrf();$st=trim($_POST['sentence_template']??'');$ca=trim($_POST['correct_answer']??'');$mode=in_array(($_POST['answer_mode']??'choice'),['choice','drag','type'],true)?$_POST['answer_mode']:'choice';$aud=trim($_POST['audio_url']??'');$up=upload_audio('audio_file');if($up)$aud=$up;if($st===''||$ca===''){flash('Заполните предложение.');redirect('fill-edit/'.$id);}$newImage=upload_image('image');db()->prepare('UPDATE fill_blank_items SET sentence_template=?,correct_answer=?,audio_url=?,answer_mode=?,image_path=COALESCE(?,image_path) WHERE id=?')->execute([$st,$ca,$aud?:null,$mode,$newImage,$id]);if($newImage&&!empty($item['image_path']))delete_file($item['image_path']);db()->prepare('DELETE FROM fill_blank_options WHERE item_id=?')->execute([$id]);foreach($_POST['option']??[] as $j=>$o){$o=trim($o);if($o!=='')db()->prepare('INSERT INTO fill_blank_options(item_id,option_text,is_correct,sort_order) VALUES(?,?,?,?)')->execute([$id,$o,strtolower($o)===strtolower($ca)?1:0,$j]);}flash('Сохранено.');redirect('course/'.$item['course_id']);}
        $o=db()->prepare('SELECT * FROM fill_blank_options WHERE item_id=? ORDER BY sort_order,id');$o->execute([$id]);$item['options']=$o->fetchAll();view('special/fill-edit',['item'=>$item,'me'=>$u]);exit;
    }
    if($action==='fill-play'&&$id){
        $q=db()->prepare('SELECT f.*,q.course_id,q.title quiz_title,q.interaction_settings_json FROM fill_blank_items f JOIN quizzes q ON q.id=f.quiz_id WHERE f.id=?');$q->execute([$id]);$item=$q->fetch();if(!$item)exit('Задание не найдено');if(!can_access_course((int)$item['course_id'],$u)||!assignment_allows((int)$item['quiz_id'],'quiz',$u))exit('Forbidden');$fSettings=qs_interaction_settings_for_row($item,'fill');$o=db()->prepare('SELECT * FROM fill_blank_options WHERE item_id=? ORDER BY '.(!empty($fSettings['shuffle_on_start'])?'RAND()':'sort_order,id'));$o->execute([$id]);view('special/fill-play',['item'=>$item,'options'=>$o->fetchAll(),'me'=>$u]);exit;
    }

    /* ---------- Memory Cards: transactional save with stable card IDs ---------- */
    if(in_array($action,['memory-create','memory-edit'],true)){
        require_role('teacher','admin');ensure_memory_game_mode_column();ensure_memory_card_content_columns();$set=null;$courseId=(int)$id;
        if($action==='memory-edit'){$q=db()->prepare("SELECT * FROM memory_sets WHERE id=? AND game_mode='flip'");$q->execute([$id]);$set=$q->fetch();if(!$set)exit('Набор не найден');$courseId=(int)$set['course_id'];$c=db()->prepare('SELECT * FROM memory_cards WHERE set_id=? ORDER BY card_number');$c->execute([$id]);$set['cards']=$c->fetchAll();}
        if(!$courseId||!can_manage_course($courseId,$u))exit('Forbidden');
        if($_SERVER['REQUEST_METHOD']==='POST'){
            check_csrf();$title=trim((string)($_POST['title']??''));$slots=array_values(array_unique(array_filter(array_map('intval',(array)($_POST['card_slot']??[])),fn($x)=>$x>0)));
            if($title===''||count($slots)<2){flash('Введите название и минимум 2 карточки.');redirect($action==='memory-edit'?'memory-edit/'.$id:'memory-create/'.$courseId);}
            $pdo=db();$uploaded=[];$deleteAfterCommit=[];$sid=0;
            try{
                $pdo->beginTransaction();
                $shuffleCards=!empty($_POST['shuffle_cards'])?1:0;
                ensure_interaction_settings_schema();
                $memSettings=qs_extract_interaction_settings_from_post($_POST,'memory');
                if(!empty($memSettings['shuffle_renumber'])||!empty($memSettings['shuffle_on_start'])){$shuffleCards=1;}
                $memSettingsJson=!empty($_POST['interaction_settings_present'])?json_encode($memSettings,JSON_UNESCAPED_UNICODE):null;
                if($set){$sid=(int)$set['id'];if($memSettingsJson!==null)$pdo->prepare("UPDATE memory_sets SET title=?,card_count=?,game_mode='flip',shuffle_cards=?,interaction_settings_json=? WHERE id=?")->execute([$title,count($slots),$shuffleCards,$memSettingsJson,$sid]);else $pdo->prepare("UPDATE memory_sets SET title=?,card_count=?,game_mode='flip',shuffle_cards=? WHERE id=?")->execute([$title,count($slots),$shuffleCards,$sid]);save_memory_set_time((int)$sid);}
                else{require_quiz_type_capacity($u,$courseId,'memory');$pdo->prepare("INSERT INTO memory_sets(course_id,title,card_count,created_by,game_mode,shuffle_cards,interaction_settings_json) VALUES(?,?,?,?,'flip',?,?)")->execute([$courseId,$title,count($slots),$u['id'],$shuffleCards,$memSettingsJson]);$sid=(int)$pdo->lastInsertId();}
                $keep=[];
                foreach($slots as $slot){
                    $text=trim((string)($_POST['card_text'][$slot]??''));
                    $questionText=trim((string)($_POST['card_question'][$slot]??''));
                    $postedType=strtolower(trim((string)($_POST['card_type'][$slot]??'info')));
                    $cardType=in_array($postedType,['question','fill','sentence','letters'],true)?$postedType:'info';
                    $taskType=in_array($cardType,['fill','sentence','letters'],true)?$cardType:null;
                    $audioUrl=trim((string)($_POST['card_audio'][$slot]??''));
                    $img=upload_image('card_image_'.$slot);if($img&&str_starts_with($img,'public/uploads/'))$uploaded[]=$img;
                    $imageUrl=trim((string)($_POST['card_image_url'][$slot]??''));if(!$img&&filter_var($imageUrl,FILTER_VALIDATE_URL)&&in_array(strtolower((string)parse_url($imageUrl,PHP_URL_SCHEME)),['http','https'],true))$img=$imageUrl;
                    $aud=upload_audio('card_audio_file_'.$slot);if($aud&&str_starts_with($aud,'public/uploads/'))$uploaded[]=$aud;
                    $options=[];$correctIndex=null;$taskJson=null;
                    if($cardType==='question'){
                        $rawOptions=is_array($_POST['card_options'][$slot]??null)?$_POST['card_options'][$slot]:[];$rawCorrect=(int)($_POST['card_correct'][$slot]??-1);$correctIndex=-1;
                        foreach($rawOptions as $rawIndex=>$rawOption){$option=trim((string)$rawOption);if($option==='')continue;if((int)$rawIndex===$rawCorrect)$correctIndex=count($options);$options[]=$option;}
                        if($questionText===''||count($options)<2||$correctIndex<0||count($options)>8)throw new RuntimeException('Для картки-питання введите текст, 2–8 варіантів і позначте правильну відповідь.');
                    }elseif($taskType!==null){
                        $rawTask=(string)($_POST['card_task_json'][$slot]??'');$decodedTask=json_decode($rawTask,true);
                        if(!is_array($decodedTask))throw new RuntimeException('Не вдалося прочитати завдання картки #'.$slot.'. Повторно відкрийте редактор і збережіть зміни.');
                        $candidateId=(string)($_POST['card_id'][$slot]??'');
                        $normal=live_normalize_closed_cards([['id'=>$candidateId!==''?$candidateId:'memory-'.$sid.'-'.$slot,'content_type'=>'task','task_type'=>$taskType,'task_payload'=>$decodedTask,'question_text'=>$questionText]]);
                        $taskPayload=$normal[0]['task_payload']??[];
                        if($questionText==='')throw new RuntimeException('Додайте інструкцію до завдання в картці #'.$slot.'.');
                        if($taskType==='fill'){
                            $sentenceTemplate=trim((string)($taskPayload['sentence_template']??''));$correctAnswer=trim((string)($taskPayload['correct_answer']??''));$taskOptions=(array)($taskPayload['options']??[]);$allowManual=!empty($taskPayload['allow_manual']);
                            if($sentenceTemplate===''||!preg_match('/_{3,}|\{\{blank\}\}/iu',$sentenceTemplate)||$correctAnswer==='')throw new RuntimeException('У картці #'.$slot.' для вставки слова потрібні речення з пропуском і правильне слово.');
                            if(count($taskOptions)>8||(!$allowManual&&(count($taskOptions)<2||!in_array($correctAnswer,$taskOptions,true))))throw new RuntimeException('У картці #'.$slot.' додайте 2–8 варіантів із правильною відповіддю або дозвольте ручне введення.');
                        }elseif($taskType==='sentence'){
                            $sentence=trim((string)($taskPayload['sentence']??''));$words=preg_split('/\s+/u',$sentence,-1,PREG_SPLIT_NO_EMPTY)?:[];
                            $tokens=(array)($taskPayload['tokens']??[]);$tokenWords=array_map(static fn($token)=>(string)($token['text']??''),$tokens);
                            if(count($words)<2)throw new RuntimeException('У картці #'.$slot.' введіть речення щонайменше з двох слів.');
                            if($tokenWords!==$words){$taskPayload=live_normalize_closed_cards([['id'=>$candidateId!==''?$candidateId:'memory-'.$sid.'-'.$slot,'content_type'=>'task','task_type'=>'sentence','task_payload'=>['sentence'=>$sentence,'tokens'=>[]]]])[0]['task_payload'];}
                        }else{
                            $correctAnswer=trim((string)($taskPayload['correct_answer']??''));$letters=preg_split('//u',$correctAnswer,-1,PREG_SPLIT_NO_EMPTY)?:str_split($correctAnswer);
                            $tileLetters=array_map(static fn($tile)=>(string)($tile['text']??''),(array)($taskPayload['letters']??[]));
                            if(preg_match('/\s/u',$correctAnswer)||count($letters)<2||count($letters)>32)throw new RuntimeException('У картці #'.$slot.' введіть одне слово довжиною 2–32 літери.');
                            if($tileLetters!==$letters){$taskPayload=live_normalize_closed_cards([['id'=>$candidateId!==''?$candidateId:'memory-'.$sid.'-'.$slot,'content_type'=>'task','task_type'=>'letters','task_payload'=>['correct_answer'=>$correctAnswer,'letters'=>[]]]])[0]['task_payload'];}
                        }
                        $taskJson=json_encode($taskPayload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
                        if($taskJson===false)throw new RuntimeException('Не вдалося зберегти структуру завдання.');
                        $text='';$options=[];$correctIndex=null;
                    }
                    $oldId=(int)($_POST['card_id'][$slot]??0);
                    $oldQ=$pdo->prepare($oldId>0?'SELECT id,image_path,audio_url FROM memory_cards WHERE set_id=? AND id=? FOR UPDATE':'SELECT id,image_path,audio_url FROM memory_cards WHERE set_id=? AND card_number=? FOR UPDATE');
                    $oldQ->execute([$sid,$oldId>0?$oldId:$slot]);$old=$oldQ->fetch()?:[];
                    if(!$img)$img=$old['image_path']??null;
                    if(!$aud)$aud=$audioUrl!==''?$audioUrl:($old['audio_url']??null);
                    if($cardType==='info'){$text=$text?:$questionText;$questionText='';if($text===''&&!$img&&!$aud)throw new RuntimeException('Заповніть вміст кожної інформаційної картки.');}
                    if($cardType==='question'){$text='';}
                    if($taskType!==null){$text='';}
                    $optionsJson=$cardType==='question'?json_encode($options,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES):null;
                    if(!empty($old['image_path'])&&$old['image_path']!==$img)$deleteAfterCommit[]=(string)$old['image_path'];
                    if(!empty($old['audio_url'])&&$old['audio_url']!==$aud)$deleteAfterCommit[]=(string)$old['audio_url'];
                    if(!empty($old['id'])){
                        $cid=(int)$old['id'];
                        $pdo->prepare('UPDATE memory_cards SET card_number=?,text_content=?,question_text=?,image_path=?,audio_url=?,content_type=?,options_json=?,correct_option_index=?,task_type=?,task_json=?,sort_order=? WHERE id=? AND set_id=?')->execute([$slot,$text,$questionText?:null,$img,$aud,$taskType!==null?'task':$cardType,$optionsJson,$correctIndex,$taskType,$taskJson,$slot,$cid,$sid]);
                    }else{
                        $pdo->prepare('INSERT INTO memory_cards(set_id,card_number,text_content,question_text,image_path,audio_url,content_type,options_json,correct_option_index,task_type,task_json,sort_order) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$sid,$slot,$text,$questionText?:null,$img,$aud,$taskType!==null?'task':$cardType,$optionsJson,$correctIndex,$taskType,$taskJson,$slot]);$cid=(int)$pdo->lastInsertId();
                    }
                    $keep[]=$cid;
                }
                if(count($keep)<2)throw new RuntimeException('Набор должен содержать минимум две карточки.');
                $marks=implode(',',array_fill(0,count($keep),'?'));
                $removed=$pdo->prepare("SELECT image_path,audio_url FROM memory_cards WHERE set_id=? AND id NOT IN ($marks)");$removed->execute(array_merge([$sid],$keep));
                foreach($removed->fetchAll() as $row){if(!empty($row['image_path']))$deleteAfterCommit[]=(string)$row['image_path'];if(!empty($row['audio_url']))$deleteAfterCommit[]=(string)$row['audio_url'];}
                $pdo->prepare("DELETE FROM memory_cards WHERE set_id=? AND id NOT IN ($marks)")->execute(array_merge([$sid],$keep));
                $pdo->prepare('UPDATE memory_sets SET card_count=? WHERE id=?')->execute([count($keep),$sid]);
                $pdo->commit();foreach(array_unique($deleteAfterCommit) as $path)delete_file($path);
                flash('Набор карточек сохранён.');redirect('course/'.$courseId);
            }catch(Throwable $e){
                if($pdo->inTransaction())$pdo->rollBack();foreach(array_unique($uploaded) as $path)delete_file($path);
                quizspace_log_failure('memory-save', $e, ['stage'=>'memory_cards_transaction', 'task_id'=>$id]);flash('Не вдалося зберегти набір: '.$e->getMessage());redirect($set?'memory-edit/'.$id:'memory-create/'.$courseId);
            }
        }
        view('special/memory-form',['set'=>$set,'courseId'=>$courseId,'me'=>$u]);exit;
    }
    /* ---------- Matching pairs: identical cards disappear ---------- */
    if(in_array($action,['pairs-create','pairs-edit'],true)){
        require_role('teacher','admin');ensure_memory_game_mode_column();
        $set=null;$cards=[];$courseId=(int)$id;
        if($action==='pairs-edit'){
            $q=db()->prepare("SELECT * FROM memory_sets WHERE id=? AND game_mode='pairs'");$q->execute([$id]);$set=$q->fetch();
            if(!$set)exit('Набір пар не знайдено');$courseId=(int)$set['course_id'];
            $c=db()->prepare('SELECT * FROM memory_cards WHERE set_id=? ORDER BY card_number');$c->execute([$id]);$cards=$c->fetchAll();
        }
        if(!$courseId||!can_manage_course($courseId,$u))exit('Forbidden');
        if($_SERVER['REQUEST_METHOD']==='POST'){
            check_csrf();$title=trim((string)($_POST['title']??''));
            $slots=array_values(array_unique(array_filter(array_map('intval',(array)($_POST['card_slot']??[])),fn($v)=>$v>0)));
            if($title===''){flash('Введите название набора.');redirect($action==='pairs-edit'?'pairs-edit/'.$id:'pairs-create/'.$courseId);}
            $pdo=db();$uploaded=[];$deleteAfterCommit=[];$sid=0;
            try {
                $pdo->beginTransaction();
                $prepared=[];
                foreach($slots as $slot){
                    $text=trim((string)($_POST['card_text'][$slot]??''));
                    $oldQ=$pdo->prepare('SELECT id,image_path FROM memory_cards WHERE set_id=? AND card_number=?');
                    $oldQ->execute([$set['id']??0,$slot]);$old=$oldQ->fetch()?:[];
                    $img=upload_image('card_image_'.$slot);
                    if($img && preg_match('~^public/uploads/~',$img))$uploaded[]=$img;
                    if(!$img)$img=consume_pending_image_upload('card_image_'.$slot);
                    $imageUrl=trim((string)($_POST['card_image_url'][$slot]??''));
                    if(!$img && preg_match('~^https?://~i',$imageUrl))$img=$imageUrl;
                    if(!$img)$img=$old['image_path']??null;
                    if($text!==''||$img){
                        $oldImage=(string)($old['image_path']??'');
                        if($oldImage!=='' && $oldImage!==$img)$deleteAfterCommit[]=$oldImage;
                        $prepared[$slot]=['text'=>$text,'image'=>$img,'id'=>(int)($old['id']??0)];
                    }
                }
                if(count($prepared)<2)throw new RuntimeException('Добавьте минимум две карточки с текстом или изображением.');
                ensure_interaction_settings_schema();
                $pSettingsJson=!empty($_POST['interaction_settings_present'])?json_encode(qs_extract_interaction_settings_from_post($_POST,'pairs'),JSON_UNESCAPED_UNICODE):null;
                if($set){
                    $sid=(int)$set['id'];
                    if($pSettingsJson!==null)$pdo->prepare("UPDATE memory_sets SET title=?,card_count=?,game_mode='pairs',interaction_settings_json=? WHERE id=?")->execute([$title,count($prepared),$pSettingsJson,$sid]);
                    else $pdo->prepare("UPDATE memory_sets SET title=?,card_count=?,game_mode='pairs' WHERE id=?")->execute([$title,count($prepared),$sid]);
                    save_memory_set_time((int)$sid);
                }else{
                    require_quiz_type_capacity($u,$courseId,'pairs');
                    $pdo->prepare("INSERT INTO memory_sets(course_id,title,card_count,created_by,game_mode,interaction_settings_json) VALUES(?,?,?,?,'pairs',?)")->execute([$courseId,$title,count($prepared),$u['id'],$pSettingsJson]);
                    $sid=(int)$pdo->lastInsertId();
                }
                $keep=[];
                foreach($prepared as $slot=>$item){
                    if($item['id']){
                        $pdo->prepare('UPDATE memory_cards SET card_number=?,text_content=?,image_path=?,audio_url=NULL,sort_order=? WHERE id=? AND set_id=?')->execute([$slot,$item['text'],$item['image'],$slot,$item['id'],$sid]);
                        $keep[]=$item['id'];
                    }else{
                        $pdo->prepare('INSERT INTO memory_cards(set_id,card_number,text_content,image_path,audio_url,sort_order) VALUES(?,?,?,?,NULL,?)')->execute([$sid,$slot,$item['text'],$item['image'],$slot]);
                        $keep[]=(int)$pdo->lastInsertId();
                    }
                }
                $marks=implode(',',array_fill(0,count($keep),'?'));
                $removedQ=$pdo->prepare("SELECT image_path FROM memory_cards WHERE set_id=? AND id NOT IN ($marks)");
                $removedQ->execute(array_merge([$sid],$keep));
                foreach($removedQ->fetchAll(PDO::FETCH_COLUMN) as $removedPath)if($removedPath)$deleteAfterCommit[]=(string)$removedPath;
                $pdo->prepare("DELETE FROM memory_cards WHERE set_id=? AND id NOT IN ($marks)")->execute(array_merge([$sid],$keep));
                $pdo->commit();
                foreach(array_unique($deleteAfterCommit) as $oldPath)delete_file($oldPath);
                flash('Режим поиска одинаковых пар сохранён.');redirect('course/'.$courseId);
            } catch(Throwable $e){
                if($pdo->inTransaction())$pdo->rollBack();
                foreach(array_unique($uploaded) as $newPath)delete_file($newPath);
                quizspace_log_failure('pairs-save', $e, ['stage'=>'pairs_cards_transaction', 'task_id'=>$id]);
                flash('Не вдалося зберегти набір: '.$e->getMessage());
                redirect($set?'pairs-edit/'.$id:'pairs-create/'.$courseId);
            }
        }
        view('special/pairs-form',['set'=>$set,'cards'=>$cards,'courseId'=>$courseId,'me'=>$u]);exit;
    }

    if($action==='memory-play'&&$id){
        ensure_memory_game_mode_column();
        ensure_memory_card_content_columns();
        $q=db()->prepare('SELECT m.*,c.id course_id FROM memory_sets m JOIN courses c ON c.id=m.course_id WHERE m.id=?');$q->execute([$id]);$set=$q->fetch();if(!$set||!can_access_course((int)$set['course_id'],$u)||!assignment_allows($id,'memory',$u))exit('Forbidden');
        $c=db()->prepare('SELECT * FROM memory_cards WHERE set_id=? ORDER BY card_number');$c->execute([$id]);$cards=$c->fetchAll();
        if(($set['game_mode']??'flip')==='pairs')view('special/pairs-play',['set'=>$set,'cards'=>$cards,'me'=>$u]);
        else{
            if(!empty($set['shuffle_cards'])&&$cards){
                $deckKey='qs_memory_deck_'.(int)$id;$currentIds=array_map(static fn($row)=>(string)$row['id'],$cards);$savedIds=array_values(array_map('strval',(array)($_SESSION[$deckKey]??[])));
                $valid=count($savedIds)===count($currentIds)&&count(array_diff($savedIds,$currentIds))===0&&count(array_diff($currentIds,$savedIds))===0;
                if(!$valid){$savedIds=$currentIds;shuffle($savedIds);$_SESSION[$deckKey]=$savedIds;}
                $byId=[];foreach($cards as $row)$byId[(string)$row['id']]=$row;$ordered=[];
                foreach($savedIds as $displayIndex=>$cardId){if(isset($byId[$cardId])){$row=$byId[$cardId];$row['display_number']=$displayIndex+1;$ordered[]=$row;}}
                if(count($ordered)===count($cards))$cards=$ordered;
            }else{unset($_SESSION['qs_memory_deck_'.(int)$id]);foreach($cards as $i=>&$row)$row['display_number']=$i+1;unset($row);}
            view('special/memory-play',['set'=>$set,'cards'=>$cards,'me'=>$u]);
        }
        exit;
    }

    if($action==='pairs-play'&&$id){
        ensure_memory_game_mode_column();
        $q=db()->prepare("SELECT m.*,c.id course_id FROM memory_sets m JOIN courses c ON c.id=m.course_id WHERE m.id=? AND m.game_mode='pairs'");$q->execute([$id]);$set=$q->fetch();
        if(!$set||!can_access_course((int)$set['course_id'],$u)||!assignment_allows($id,'memory',$u))exit('Forbidden');
        $c=db()->prepare('SELECT * FROM memory_cards WHERE set_id=? ORDER BY card_number');$c->execute([$id]);$cards=$c->fetchAll();
        if(count($cards)<2)exit('В этом наборе должно быть минимум две пары.');
        view('special/pairs-play',['set'=>$set,'cards'=>$cards,'me'=>$u]);exit;
    }

    /* ---------- Classroom assignments: normal + interactive ---------- */
    if($action==='assignment-create'){
        require_role('teacher','admin');
        $courseId=(int)($id??($_GET['course_id']??0));
        // A missing course in a shortcut URL should not become course_id=0 (which violates assignments_ibfk_1).
        if($courseId<=0){
            if(($u['role']??'')==='admin'){$cq=db()->query('SELECT id FROM courses ORDER BY id DESC LIMIT 1');$courseId=(int)($cq->fetchColumn()?:0);}
            else{$cq=db()->prepare('SELECT id FROM courses WHERE teacher_id=? ORDER BY id DESC LIMIT 1');$cq->execute([(int)$u['id']]);$courseId=(int)($cq->fetchColumn()?:0);}
        }
        $courseExists=false;
        if($courseId>0){$cq=db()->prepare('SELECT id FROM courses WHERE id=?');$cq->execute([$courseId]);$courseExists=(bool)$cq->fetchColumn();}
        if(!$courseExists){flash('Не найден курс для программного задания. Откройте его из существующего курса или сначала создайте курс.');redirect(($u['role']??'')==='admin'?'admin/teachers':'teacher/courses');}
        if(!can_manage_course($courseId,$u)){http_response_code(403);exit('Forbidden');}
        if($_SERVER['REQUEST_METHOD']==='POST'){
            check_csrf();$type=trim($_POST['content_type']??'quiz');$contentId=(int)($_POST['content_id']??0);$students=array_values(array_unique(array_filter(array_map('intval',is_array($_POST['student_id']??null)?$_POST['student_id']:[]))));
            $freeTitle=trim($_POST['free_title']??'');$freeBody=trim($_POST['free_instructions']??'');$starterCode=(string)($_POST['code_starter_code']??'');if(strlen($starterCode)>200000){flash('Стартовий код не повинен перевищувати 200 КБ.');redirect('assignment-create/'.$courseId);}
            // Programming and free-response assignments use the existing 'free' storage table,
            // while assignment_kind makes their teacher/student-facing types explicitly separate.
            $isFreeLike=in_array($type,['free','programming'],true);
            $assignmentKind=$type==='programming'?'programming':'free';
            $answerMode=$assignmentKind==='programming'?'code':'text';
            $codeLanguage=in_array(($_POST['code_language']??'python'),['python','javascript','c','cpp','java','html'],true)?$_POST['code_language']:'python';
            if(!in_array($type,['quiz','memory','matching','roulette','free','programming'],true)){flash('Неизвестный тип задания.');redirect('assignment-create/'.$courseId);}
            if(!$students || ($isFreeLike ? (!$freeTitle || !$freeBody) : !$contentId)){flash($isFreeLike ? 'Укажите название, условие и выберите хотя бы одного ученика.' : 'Укажите задание и выберите хотя бы одного ученика.');redirect('assignment-create/'.$courseId);}
            $attemptsRaw=trim((string)($_POST['attempts_limit']??''));
            if($attemptsRaw!==''&&(!ctype_digit($attemptsRaw)||(int)$attemptsRaw<1||(int)$attemptsRaw>2147483647)){
                flash('Лимит попыток должен быть положительным целым числом.');
                redirect('assignment-create/'.$courseId);
            }
            if($isFreeLike)$contentId=0;
            try{
                if($isFreeLike)ensure_free_assignment_columns();
                // Lock the exact course row in the same transaction as the assignment insert.
                // This prevents a stale/deleted course ID from reaching assignments.course_id.
                db()->beginTransaction();
                $cq=db()->prepare('SELECT id FROM courses WHERE id=? FOR UPDATE');$cq->execute([$courseId]);
                if(!$cq->fetchColumn())throw new RuntimeException('Курс удалён или больше не существует.');
                if($students){
                    $marks=implode(',',array_fill(0,count($students),'?'));
                    $members=db()->prepare("SELECT COUNT(DISTINCT cm.student_id) FROM course_members cm JOIN users u ON u.id=cm.student_id WHERE cm.course_id=? AND cm.status='active' AND cm.student_id IN ($marks) AND u.role='student'");
                    $members->execute(array_merge([$courseId],$students));
                    if((int)$members->fetchColumn()!==count($students)){
                        throw new RuntimeException('Список учеников изменился. Обновите страницу курса и выберите учеников заново.');
                    }
                }
                // Legacy production schema also requires title, type and material_id.
                // Resolve the selected material title only from an allow-listed table.
                $assignmentTitle=$freeTitle;
                $legacyType=['quiz'=>'quiz','memory'=>'flashcards','matching'=>'matching','roulette'=>'bank','free'=>'quiz','programming'=>'quiz'][$type] ?? 'quiz';
                if(!$isFreeLike){
                    $materialTable=['quiz'=>'quizzes','memory'=>'memory_sets','matching'=>'matching_sets','roulette'=>'roulette_sets'][$type] ?? null;
                    if($materialTable){
                        $tq=db()->prepare("SELECT title FROM {$materialTable} WHERE id=? AND course_id=? LIMIT 1");
                        $tq->execute([$contentId,$courseId]);
                        $assignmentTitle=trim((string)($tq->fetchColumn() ?: ''));
                    }
                    if($assignmentTitle==='') throw new RuntimeException('Выбранный материал не найден в указанном курсе (type='.$type.', content_id='.$contentId.').');
                }
                $dueAt=trim((string)($_POST['due_at']??''));
                if($dueAt!=='')$dueAt=str_replace('T',' ',$dueAt);
                // Keep empty optional fields out of INSERT so the database default can apply.
                $storedContentType=$isFreeLike?'free':$type;
                $assignmentColumns=['course_id','content_type','content_id','assigned_by','title','type','material_id'];
                $assignmentValues=[$courseId,$storedContentType,$contentId,(int)$u['id'],$assignmentTitle,$legacyType,$contentId];
                foreach(['available_from','available_until'] as $dateField){
                    $dateValue=trim((string)($_POST[$dateField]??''));
                    if($dateValue!==''){
                        $assignmentColumns[]=$dateField;
                        $assignmentValues[]=str_replace('T',' ',$dateValue);
                    }
                }
                if($dueAt!==''){
                    $assignmentColumns[]='due_at';
                    $assignmentValues[]=$dueAt;
                }
                if($attemptsRaw!==''){
                    $assignmentColumns[]='attempts_limit';
                    $assignmentValues[]=(int)$attemptsRaw;
                }
                $columnSql=implode(',',array_map(static fn(string $column): string=>'`'.$column.'`',$assignmentColumns));
                $valueSql=implode(',',array_fill(0,count($assignmentValues),'?'));
                $insertAssignment=db()->prepare("INSERT INTO assignments($columnSql) VALUES($valueSql)");
                $insertAssignment->execute($assignmentValues);
                $aid=(int)db()->lastInsertId();
                if($isFreeLike){ensure_free_assignment_columns();db()->prepare('INSERT INTO free_assignments(assignment_id,title,instructions,answer_mode,code_language,starter_code,assignment_kind) VALUES(?,?,?,?,?,?,?)')->execute([$aid,$freeTitle,$freeBody,$answerMode,$codeLanguage,$answerMode==='code'?$starterCode:null,$assignmentKind]);}
                foreach($students as $sid)db()->prepare('INSERT INTO assignment_students(assignment_id,student_id) VALUES(?,?)')->execute([$aid,$sid]);
                db()->commit();
            }catch(Throwable $e){
                if(db()->inTransaction())db()->rollBack();
                $reference=bin2hex(random_bytes(4));
                $errInfo=$e instanceof PDOException?($e->errorInfo??[]):[];
                $nullColumn=null;
                if($e instanceof PDOException&&preg_match("/Column '([^']+)' cannot be null/i",$e->getMessage(),$nullMatch))$nullColumn=$nullMatch[1];
                $assignmentLog='[QuizSpace assignment-create] ref='.$reference.' course_id='.$courseId.' user_id='.(int)$u['id'].' type='.$type.' content_id='.$contentId.' exception='.get_class($e).' SQLSTATE='.($errInfo[0]??($e instanceof PDOException?$e->getCode():'')).' driver_code='.($errInfo[1]??'').' null_column='.($nullColumn??'').' driver_message='.($errInfo[2]??'').' message='.$e->getMessage();
                error_log($assignmentLog);
                if(!($e instanceof PDOException) && $e instanceof RuntimeException){
                    flash('Задание не сохранено: '.$e->getMessage());
                }elseif($e instanceof PDOException){
                    $sqlState=(string)($errInfo[0]??$e->getCode());
                    $driverCode=(string)($errInfo[1]??'не указан');
                    $columnHint=$nullColumn?' Поле «'.$nullColumn.'» обязательно, но сервер получил пустое значение.':'';
                    flash('Ошибка базы данных при сохранении задания (SQLSTATE '.$sqlState.', код '.$driverCode.').'.$columnHint.' Код обращения: '.$reference.'. Сообщите администратору эти коды и время попытки.');
                }else{
                    flash('Не удалось сохранить задание. Код ошибки: '.$reference.'. Передайте этот код администратору и проверьте журнал PHP.');
                }
                redirect('assignment-create/'.$courseId);
            }
            flash($isFreeLike ? ($assignmentKind==='programming' ? 'Завдання з програмування призначено учням.' : 'Вільне завдання призначено.') : 'Завдання призначено.');
            redirect('course/'.$courseId);
        }
        $st=db()->prepare("SELECT u.id,u.name,u.email FROM course_members cm JOIN users u ON u.id=cm.student_id WHERE cm.course_id=? AND cm.status='active' ORDER BY u.name");$st->execute([$courseId]);$students=$st->fetchAll();
        $items=[];
        $q=db()->prepare("SELECT id,title,'quiz' content_type FROM quizzes WHERE course_id=? ORDER BY title");$q->execute([$courseId]);$items=array_merge($items,$q->fetchAll());
        $q=db()->prepare("SELECT id,title,'memory' content_type FROM memory_sets WHERE course_id=? ORDER BY title");$q->execute([$courseId]);$items=array_merge($items,$q->fetchAll());
        $q=db()->prepare("SELECT id,title,'matching' content_type FROM matching_sets WHERE course_id=? ORDER BY title");$q->execute([$courseId]);$items=array_merge($items,$q->fetchAll());
        $q=db()->prepare("SELECT id,title,'roulette' content_type FROM roulette_sets WHERE course_id=? ORDER BY title");$q->execute([$courseId]);$items=array_merge($items,$q->fetchAll());
        $labels=['quiz'=>'Квіз / інтерактив','memory'=>'Закриті картки / Знайди пари','matching'=>'Зіставлення','roulette'=>'Рулетка','programming'=>'Програмування','free'=>'Вільне завдання'];
        view('special/assignment-form',['courseId'=>$courseId,'students'=>$students,'assignItems'=>$items,'labels'=>$labels,'defaultCodeMode'=>(($_GET['mode']??'')==='code'),'me'=>$u]);exit;
    }


    /* ---------- Server-side draft saving for Code Lab course assignments ---------- */
    if ($action === 'code-task-save' && $id && $_SERVER['REQUEST_METHOD']==='POST') {
        $u=require_login();ensure_code_assignment_workspace_schema();header('Content-Type: application/json; charset=utf-8');
        $sentCsrf=(string)($_SERVER['HTTP_X_QUIZSPACE_CSRF']??'');
        if($sentCsrf===''||!hash_equals((string)($_SESSION['csrf']??''),$sentCsrf)){http_response_code(419);echo json_encode(['ok'=>false,'error'=>'Сесія захисту застаріла. Оновіть сторінку.'],JSON_UNESCAPED_UNICODE);exit;}
        $payload=json_decode((string)file_get_contents('php://input'),true);
        if(!is_array($payload)){http_response_code(400);echo json_encode(['ok'=>false,'error'=>'Некоректний запит.']);exit;}
        $source=(string)($payload['source']??'');$stdin=(string)($payload['stdin']??'');$requestedLang=(string)($payload['language']??'');
        if(trim($source)===''||strlen($source)>200000||strlen($stdin)>100000){http_response_code(400);echo json_encode(['ok'=>false,'error'=>'Код має містити від 1 до 200 КБ, stdin — до 100 КБ.'],JSON_UNESCAPED_UNICODE);exit;}
        $q=db()->prepare("SELECT a.id,fa.code_language FROM assignments a JOIN free_assignments fa ON fa.assignment_id=a.id JOIN assignment_students ast ON ast.assignment_id=a.id WHERE a.id=? AND ast.student_id=? AND a.content_type='free' AND fa.answer_mode='code' LIMIT 1");
        $q->execute([(int)$id,(int)$u['id']]);$task=$q->fetch();
        if(!$task){http_response_code(403);echo json_encode(['ok'=>false,'error'=>'Програмне завдання не призначене цьому обліковому запису.'],JSON_UNESCAPED_UNICODE);exit;}
        $lang=in_array($requestedLang,['python','javascript','c','cpp','java','html'],true)?$requestedLang:(string)$task['code_language'];
        db()->prepare("INSERT INTO code_assignment_workspaces(assignment_id,student_id,source_code,stdin_data,code_language,status,saved_at,submitted_at) VALUES(?,?,?,?,?,'draft',NOW(),NULL) ON DUPLICATE KEY UPDATE source_code=VALUES(source_code),stdin_data=VALUES(stdin_data),code_language=VALUES(code_language),status='draft',saved_at=NOW(),submitted_at=NULL")
          ->execute([(int)$id,(int)$u['id'],$source,$stdin,$lang]);
        echo json_encode(['ok'=>true,'saved_at'=>date('Y-m-d H:i:s')],JSON_UNESCAPED_UNICODE);exit;
    }

    /* ---------- Unified teacher assignment journal: submissions + quiz attempts ---------- */
    if ($action === 'free-submissions' && $id) {
        $u=require_role('teacher','admin');
        ensure_free_assignment_columns();
        ensure_code_assignment_workspace_schema();
        db()->exec("CREATE TABLE IF NOT EXISTS free_submission_files (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, submission_id BIGINT UNSIGNED NOT NULL, file_path VARCHAR(500) NOT NULL, file_name VARCHAR(255) NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_submission_files_submission(submission_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $courseId=(int)$id;
        if(!can_manage_course($courseId,$u)){http_response_code(403);exit('Forbidden');}

        if($_SERVER['REQUEST_METHOD']==='POST'){
            check_csrf();
            $assignmentId=(int)($_POST['assignment_id']??0);
            $studentId=(int)($_POST['student_id']??0);
            $grade=trim((string)($_POST['grade']??''));
            $feedback=trim((string)($_POST['teacher_feedback']??''));
            if($grade!=='' && (!is_numeric($grade)||(float)$grade<0||(float)$grade>100)){
                flash('Оцінка має бути від 0 до 100.');
                redirect('free-submissions/'.$courseId);
            }
            $valid=db()->prepare("SELECT 1 FROM assignments a JOIN assignment_students ast ON ast.assignment_id=a.id WHERE a.id=? AND a.course_id=? AND a.content_type='free' AND ast.student_id=? LIMIT 1");
            $valid->execute([$assignmentId,$courseId,$studentId]);
            if(!$valid->fetchColumn()){http_response_code(404);exit('Назначение не знайдено');}
            $hasSubmission=db()->prepare('SELECT id FROM free_submissions WHERE assignment_id=? AND student_id=? LIMIT 1');
            $hasSubmission->execute([$assignmentId,$studentId]);
            if(!$hasSubmission->fetchColumn()){http_response_code(404);exit('Учень ще не надіслав роботу');}
            db()->prepare('UPDATE free_submissions SET grade=?,teacher_feedback=? WHERE assignment_id=? AND student_id=?')
                ->execute([$grade===''?null:(float)$grade,$feedback===''?null:$feedback,$assignmentId,$studentId]);
            flash('Оцінку та коментар збережено.');
            redirect('free-submissions/'.$courseId);
        }

        // One row per assigned student. This includes ordinary quizzes and interactive assignments,
        // not only free-response work. Existing assignment/submission rows are only read here.
        $q=db()->prepare("SELECT
                a.id assignment_id,a.course_id,a.content_type,a.content_id,a.type legacy_assignment_type,a.material_id legacy_material_id,a.title assignment_label,a.due_at,
                CASE
                    WHEN a.content_type='free' THEN fa.title
                    WHEN a.content_type IN ('quiz','flashcards') THEN q.title
                    WHEN a.content_type='memory' THEN ms.title
                    WHEN a.content_type='matching' THEN mt.title
                    WHEN a.content_type='roulette' THEN rs.title
                    WHEN a.content_type='bank' THEN 'Банк Питання → Відповідь'
                    ELSE COALESCE(a.title,a.content_type)
                END title,
                fa.instructions,fa.answer_mode,fa.assignment_kind,
                COALESCE(w.code_language,fa.code_language) code_language,
                w.stdin_data stdin_data,w.id workspace_id,w.source_code draft_source_code,w.saved_at draft_saved_at,w.status workspace_status,
                s.id submission_id,COALESCE(s.answer_text,w.source_code) answer_text,s.submitted_at,
                s.attachment_path,s.attachment_name,s.teacher_feedback,s.grade,
                ast.student_id,u.name student_name,u.email student_email
            FROM assignments a
            JOIN assignment_students ast ON ast.assignment_id=a.id
            JOIN users u ON u.id=ast.student_id
            LEFT JOIN free_assignments fa ON fa.assignment_id=a.id AND a.content_type='free'
            LEFT JOIN quizzes q ON q.id=a.content_id AND a.content_type IN ('quiz','flashcards')
            LEFT JOIN memory_sets ms ON ms.id=a.content_id AND a.content_type='memory'
            LEFT JOIN matching_sets mt ON mt.id=a.content_id AND a.content_type='matching'
            LEFT JOIN roulette_sets rs ON rs.id=a.content_id AND a.content_type='roulette'
            LEFT JOIN free_submissions s ON s.assignment_id=a.id AND s.student_id=ast.student_id
            LEFT JOIN code_assignment_workspaces w ON w.assignment_id=a.id AND w.student_id=ast.student_id
            WHERE a.course_id=?
            ORDER BY a.id DESC,u.name");
        $q->execute([$courseId]);
        $submissions=$q->fetchAll();

        // Quiz attempts are stored in the existing attempts/result_answers tables.
        // Group them by student and material, then attach only types belonging to each assignment.
        $attemptQuery=db()->prepare("SELECT a.*,COALESCE(ra.correct_count,a.score,0) correct_count,COALESCE(ra.answer_count,a.total,0) answer_count FROM attempts a LEFT JOIN (SELECT attempt_id,SUM(CASE WHEN is_correct=1 THEN 1 ELSE 0 END) correct_count,COUNT(*) answer_count FROM result_answers GROUP BY attempt_id) ra ON ra.attempt_id=a.id WHERE a.course_id=? ORDER BY a.id DESC");
        $attemptQuery->execute([$courseId]);
        $attemptsByStudentMaterial=[];
        $unknownAttemptsByStudentMaterial=[];
        $knownJournalAttemptTypes=['quiz','true_false','truefalse','qa','fill','sentence','letters','flashcards','bank','memory','pairs','matching','roulette'];
        foreach($attemptQuery->fetchAll() as $attempt){
            $key=(int)$attempt['student_id'].'|'.(int)$attempt['material_id'];
            $attemptsByStudentMaterial[$key][]=$attempt;
            $rawAttemptType=trim((string)($attempt['type']??''));
            if((int)($attempt['material_id']??0)>0 && !in_array($rawAttemptType,$knownJournalAttemptTypes,true)){
                $unknownAttemptsByStudentMaterial[$key][]=$attempt;
            }
        }
        $assignmentCandidatesByStudentMaterial=[];
        foreach($submissions as $candidateSubmission){
            if(($candidateSubmission['content_type']??'')==='free')continue;
            $candidateMaterialIds=array_unique(array_filter([
                (int)($candidateSubmission['content_id']??0),
                (int)($candidateSubmission['legacy_material_id']??0),
            ],static fn($value)=>$value>0));
            foreach($candidateMaterialIds as $candidateMaterialId){
                $candidateKey=(int)$candidateSubmission['student_id'].'|'.$candidateMaterialId;
                $assignmentCandidatesByStudentMaterial[$candidateKey][(int)$candidateSubmission['assignment_id']]=true;
            }
        }
        $allowedAttemptTypes=[
            'quiz'=>['quiz','true_false','qa','fill','sentence','letters','flashcards','bank'],
            'flashcards'=>['flashcards'],
            'memory'=>['memory','pairs'],
            'matching'=>['matching'],
            'bank'=>['bank'],
        ];
        foreach($submissions as &$submissionRow){
            $submissionRow['attempts']=[];
            $contentType=(string)$submissionRow['content_type'];
            $types=$allowedAttemptTypes[$contentType]??[];
            $materialIds=array_values(array_unique(array_filter([
                (int)($submissionRow['content_id']??0),
                (int)($submissionRow['legacy_material_id']??0),
            ],static fn($value)=>$value>0)));
            if($types){
                foreach($materialIds as $materialId){
                    $key=(int)$submissionRow['student_id'].'|'.$materialId;
                    foreach(($attemptsByStudentMaterial[$key]??[]) as $attempt){
                        if(in_array((string)$attempt['type'],$types,true))$submissionRow['attempts'][]=$attempt;
                    }
                }
            }
            $attachedAttemptIds=[];
            foreach($submissionRow['attempts'] as $attachedAttempt)$attachedAttemptIds[(int)$attachedAttempt['id']]=true;
            foreach($materialIds as $materialId){
                $key=(int)$submissionRow['student_id'].'|'.$materialId;
                $candidateAssignments=$assignmentCandidatesByStudentMaterial[$key]??[];
                if(count($candidateAssignments)!==1 || !isset($candidateAssignments[(int)$submissionRow['assignment_id']]))continue;
                foreach(($unknownAttemptsByStudentMaterial[$key]??[]) as $legacyAttempt){
                    $legacyAttemptId=(int)$legacyAttempt['id'];
                    if(!isset($attachedAttemptIds[$legacyAttemptId])){
                        $submissionRow['attempts'][]=$legacyAttempt;
                        $attachedAttemptIds[$legacyAttemptId]=true;
                    }
                }
            }
            foreach($submissionRow['attempts'] as &$displayAttempt){
                $rawType=trim((string)($displayAttempt['type']??''));
                $displayAttempt['display_type']=in_array($rawType,$knownJournalAttemptTypes,true)?$rawType:($allowedAttemptTypes[$contentType][0]??'');
            }
            unset($displayAttempt);
            usort($submissionRow['attempts'],static fn($left,$right)=>(int)$right['id']<=>(int)$left['id']);
        }
        unset($submissionRow);

        $filesBySubmission=[];
        $fq=db()->prepare("SELECT f.* FROM free_submission_files f
            JOIN free_submissions s ON s.id=f.submission_id
            JOIN assignments a ON a.id=s.assignment_id
            WHERE a.course_id=? AND a.content_type='free' ORDER BY f.id");
        $fq->execute([$courseId]);
        foreach($fq->fetchAll() as $fr)$filesBySubmission[(int)$fr['submission_id']][]=$fr;

        $cq=db()->prepare('SELECT title FROM courses WHERE id=?');
        $cq->execute([$courseId]);
        $courseTitle=(string)$cq->fetchColumn();
        view('teacher/free-submissions',['courseId'=>$courseId,'courseTitle'=>$courseTitle,'submissions'=>$submissions,'filesBySubmission'=>$filesBySubmission,'me'=>$u]);
        exit;
    }

    if ($action === 'free-submission-attachment' && $id) {
        $u=require_login();db()->exec("CREATE TABLE IF NOT EXISTS free_submission_files (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, submission_id BIGINT UNSIGNED NOT NULL, file_path VARCHAR(500) NOT NULL, file_name VARCHAR(255) NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_submission_files_submission(submission_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $q=db()->prepare("SELECT f.file_path,f.file_name,s.student_id,a.course_id FROM free_submission_files f JOIN free_submissions s ON s.id=f.submission_id JOIN assignments a ON a.id=s.assignment_id WHERE f.id=? AND a.content_type='free'");$q->execute([$id]);$file=$q->fetch();
        $isOwner=$file&&($u['role']??'')==='student'&&(int)$file['student_id']===(int)$u['id'];
        $isTeacher=$file&&in_array(($u['role']??''),['teacher','admin'],true)&&can_manage_course((int)$file['course_id'],$u);
        if(!$file||(!$isOwner&&!$isTeacher)){http_response_code(403);exit('Forbidden');}
        $relative=ltrim((string)$file['file_path'],'/');if($relative===''||str_contains($relative,'..')){http_response_code(404);exit('Файл не найден');}
        $full=__DIR__.'/public/uploads/'.$relative;if(!is_file($full)){http_response_code(404);exit('Файл не найден');}
        header('X-Content-Type-Options: nosniff');header('Content-Type: application/octet-stream');header('Content-Length: '.filesize($full));header('Content-Disposition: attachment; filename="'.rawurlencode(basename((string)$file['file_name'])).'"');readfile($full);exit;
    }


    if ($action === 'free-submission-preview' && $id) {
        $u=require_login();
        db()->exec("CREATE TABLE IF NOT EXISTS free_submission_files (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, submission_id BIGINT UNSIGNED NOT NULL, file_path VARCHAR(500) NOT NULL, file_name VARCHAR(255) NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_submission_files_submission(submission_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $q=db()->prepare("SELECT f.file_path,f.file_name,s.student_id,a.course_id FROM free_submission_files f JOIN free_submissions s ON s.id=f.submission_id JOIN assignments a ON a.id=s.assignment_id WHERE f.id=? AND a.content_type='free'");
        $q->execute([$id]);$file=$q->fetch();
        $isOwner=$file&&($u['role']??'')==='student'&&(int)$file['student_id']===(int)$u['id'];
        $isTeacher=$file&&in_array(($u['role']??''),['teacher','admin'],true)&&can_manage_course((int)$file['course_id'],$u);
        if(!$file||(!$isOwner&&!$isTeacher)){http_response_code(404);exit('Файл не знайдено.');}
        $relative=ltrim((string)$file['file_path'],'/');
        if($relative===''||str_contains($relative,'..')){http_response_code(404);exit('Файл не знайдено.');}
        $full=__DIR__.'/public/uploads/'.$relative;
        if(!is_file($full)){http_response_code(404);exit('Файл не знайдено.');}
        $extension=strtolower(pathinfo((string)$file['file_name'],PATHINFO_EXTENSION));
        $textExtensions=['txt','md','csv','json','xml','py','c','h','cpp','hpp','java','js','ts','css'];
        $mime='application/octet-stream';
        if(in_array($extension,$textExtensions,true))$mime='text/plain; charset=utf-8';
        elseif($extension==='pdf')$mime='application/pdf';
        elseif(in_array($extension,['png','jpg','jpeg','gif','webp'],true)){
            $mime=match($extension){'png'=>'image/png','jpg','jpeg'=>'image/jpeg','gif'=>'image/gif','webp'=>'image/webp',default=>'application/octet-stream'};
        }
        $inline=$mime!=='application/octet-stream';
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, max-age=0');
        header('Content-Type: '.$mime);
        header('Content-Length: '.filesize($full));
        header('Content-Disposition: '.($inline?'inline':'attachment').'; filename="'.rawurlencode(basename((string)$file['file_name'])).'"');
        if($extension==='pdf')header("Content-Security-Policy: default-src 'none'; frame-ancestors 'self'; sandbox");
        readfile($full);exit;
    }

    if ($action === 'free-submission-preview-single' && $id) {
        $u=require_login();
        $q=db()->prepare("SELECT s.attachment_path,s.attachment_name,s.student_id,a.course_id FROM free_submissions s JOIN assignments a ON a.id=s.assignment_id WHERE s.id=? AND a.content_type='free'");
        $q->execute([$id]);$file=$q->fetch();
        $isOwner=$file&&($u['role']??'')==='student'&&(int)$file['student_id']===(int)$u['id'];
        $isTeacher=$file&&in_array(($u['role']??''),['teacher','admin'],true)&&can_manage_course((int)$file['course_id'],$u);
        if(!$file||(!$isOwner&&!$isTeacher)){http_response_code(404);exit('Файл не знайдено.');}
        $relative=ltrim((string)$file['attachment_path'],'/');
        if($relative===''||str_contains($relative,'..')){http_response_code(404);exit('Файл не знайдено.');}
        $full=__DIR__.'/public/uploads/'.$relative;
        if(!is_file($full)){http_response_code(404);exit('Файл не знайдено.');}
        $extension=strtolower(pathinfo((string)($file['attachment_name']?:$relative),PATHINFO_EXTENSION));
        $textExtensions=['txt','md','csv','json','xml','py','c','h','cpp','hpp','java','js','ts','css'];
        $mime='application/octet-stream';
        if(in_array($extension,$textExtensions,true))$mime='text/plain; charset=utf-8';
        elseif($extension==='pdf')$mime='application/pdf';
        elseif(in_array($extension,['png','jpg','jpeg','gif','webp'],true))$mime=match($extension){'png'=>'image/png','jpg','jpeg'=>'image/jpeg','gif'=>'image/gif','webp'=>'image/webp',default=>'application/octet-stream'};
        $inline=$mime!=='application/octet-stream';
        $name=(string)($file['attachment_name']?:basename($full));
        header('X-Content-Type-Options: nosniff');header('Cache-Control: private, no-store, max-age=0');header('Content-Type: '.$mime);header('Content-Length: '.filesize($full));
        header('Content-Disposition: '.($inline?'inline':'attachment').'; filename="'.rawurlencode(basename($name)).'"');
        if($extension==='pdf')header("Content-Security-Policy: default-src 'none'; frame-ancestors 'self'; sandbox");
        readfile($full);exit;
    }

    if ($action === 'free-submission-file' && $id) {
        $u=require_login();$submissionId=(int)$id;
        $q=db()->prepare("SELECT s.attachment_path,s.attachment_name,s.student_id,a.course_id FROM free_submissions s JOIN assignments a ON a.id=s.assignment_id WHERE s.id=? AND a.content_type='free'");$q->execute([$submissionId]);$file=$q->fetch();
        $isOwner=$file&&($u['role']??'')==='student'&&(int)$file['student_id']===(int)$u['id'];
        $isTeacher=$file&&in_array(($u['role']??''),['teacher','admin'],true)&&can_manage_course((int)$file['course_id'],$u);
        if(!$file||(!$isOwner&&!$isTeacher)){http_response_code(403);exit('Forbidden');}
        $relative=ltrim((string)$file['attachment_path'],'/');if($relative===''||str_contains($relative,'..')){http_response_code(404);exit('Файл не знайдено');}
        $full=__DIR__.'/public/uploads/'.$relative;if(!is_file($full)){http_response_code(404);exit('Файл не знайдено');}
        $name=(string)($file['attachment_name']?:basename($full));header('X-Content-Type-Options: nosniff');header('Content-Type: application/octet-stream');header('Content-Length: '.filesize($full));header('Content-Disposition: attachment; filename="'.rawurlencode(basename($name)).'"');readfile($full);exit;
    }

    /* ---------- Free-response assignment and student attachment ---------- */
    if ($action === 'free-task' && $id) {
        $u=require_login();ensure_free_assignment_columns();
        $q=db()->prepare('SELECT a.id,a.course_id,a.due_at,fa.title,fa.instructions,fa.answer_mode,fa.assignment_kind,fa.code_language,fa.starter_code FROM assignments a JOIN free_assignments fa ON fa.assignment_id=a.id JOIN assignment_students ast ON ast.assignment_id=a.id WHERE a.id=? AND ast.student_id=? AND a.content_type="free" LIMIT 1');
        $q->execute([$id,(int)$u['id']]);$task=$q->fetch();
        if(!$task) { http_response_code(403); exit('Это задание не назначено вашему аккаунту.'); }
        $q=db()->prepare('SELECT * FROM free_submissions WHERE assignment_id=? AND student_id=? LIMIT 1');$q->execute([$id,(int)$u['id']]);$submission=$q->fetch();$codeWorkspace=null;if(($task['answer_mode']??'text')==='code'){ensure_code_assignment_workspace_schema();$wq=db()->prepare('SELECT * FROM code_assignment_workspaces WHERE assignment_id=? AND student_id=? LIMIT 1');$wq->execute([$id,(int)$u['id']]);$codeWorkspace=$wq->fetch();if($codeWorkspace){$submission=$submission?:[];$submission['answer_text']=$codeWorkspace['source_code'];$submission['code_stdin']=$codeWorkspace['stdin_data']??'';$submission['code_language']=$codeWorkspace['code_language']??$task['code_language'];$submission['workspace_status']=$codeWorkspace['status'];}}db()->exec("CREATE TABLE IF NOT EXISTS free_submission_files (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, submission_id BIGINT UNSIGNED NOT NULL, file_path VARCHAR(500) NOT NULL, file_name VARCHAR(255) NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_submission_files_submission(submission_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");$attachments=[];if(!empty($submission['id'])){$fq=db()->prepare('SELECT * FROM free_submission_files WHERE submission_id=? ORDER BY id');$fq->execute([$submission['id']]);$attachments=$fq->fetchAll();}
        if($_SERVER['REQUEST_METHOD']==='POST'){
            check_csrf();$answer=trim($_POST['answer_text']??'');$newFiles=[];$allowed=['txt','md','pdf','doc','docx','odt','png','jpg','jpeg','gif','webp','py','c','h','cpp','hpp','java','js','ts','html','css','json','xml','csv','xlsx','zip','mp4','webm','mov','m4v'];
            $names=$_FILES['attachments']['name']??[];$tmps=$_FILES['attachments']['tmp_name']??[];$sizes=$_FILES['attachments']['size']??[];$errs=$_FILES['attachments']['error']??[];
            for($i=0;$i<count($names);$i++){if(($errs[$i]??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE)continue;$fName=(string)$names[$i];$ext=strtolower(pathinfo($fName,PATHINFO_EXTENSION));if(($errs[$i]??UPLOAD_ERR_OK)!==UPLOAD_ERR_OK||($sizes[$i]??0)>50*1024*1024){flash('Каждый файл должен быть не больше 50 МБ.');redirect('free-task/'.$id);}if(!in_array($ext,$allowed,true)){flash('Тип файла не разрешён: '.e($fName));redirect('free-task/'.$id);} $dir=__DIR__.'/public/uploads/assignments';if(!is_dir($dir))mkdir($dir,0755,true);$safe=bin2hex(random_bytes(16)).'.'.$ext;if(!move_uploaded_file($tmps[$i],$dir.'/'.$safe)){flash('Не удалось сохранить файл.');redirect('free-task/'.$id);}$newFiles[]=['path'=>'assignments/'.$safe,'name'=>basename($fName)];}
            if($answer===''&&!$newFiles&&empty($submission['attachment_path'])&&empty($attachments)){flash(($task['answer_mode']??'text')==='code'?'Напишіть код перед відправленням.':'Напишите ответ или прикрепите файл.');redirect('free-task/'.$id);}
            if(strlen($answer)>200000){flash('Відповідь не повинна перевищувати 200 КБ.');redirect('free-task/'.$id);}
            db()->prepare('INSERT INTO free_submissions(assignment_id,student_id,answer_text,submitted_at) VALUES(?,?,?,NOW()) ON DUPLICATE KEY UPDATE answer_text=VALUES(answer_text),submitted_at=NOW()')->execute([$id,(int)$u['id'],$answer]);
            if(($task['answer_mode']??'text')==='code'){ensure_code_assignment_workspace_schema();$stdinValue=(string)($_POST['code_stdin']??'');$submittedLanguage=(string)($_POST['code_language']??$task['code_language']);if(!in_array($submittedLanguage,['python','javascript','c','cpp','java','html'],true))$submittedLanguage=(string)$task['code_language'];db()->prepare("INSERT INTO code_assignment_workspaces(assignment_id,student_id,source_code,stdin_data,code_language,status,saved_at,submitted_at) VALUES(?,?,?,?,?,'submitted',NOW(),NOW()) ON DUPLICATE KEY UPDATE source_code=VALUES(source_code),stdin_data=VALUES(stdin_data),code_language=VALUES(code_language),status='submitted',saved_at=NOW(),submitted_at=NOW()")->execute([$id,(int)$u['id'],$answer,$stdinValue,$submittedLanguage]);}
            $sq=db()->prepare('SELECT id FROM free_submissions WHERE assignment_id=? AND student_id=?');$sq->execute([$id,(int)$u['id']]);$submissionId=(int)$sq->fetchColumn();foreach($newFiles as $nf)db()->prepare('INSERT INTO free_submission_files(submission_id,file_path,file_name) VALUES(?,?,?)')->execute([$submissionId,$nf['path'],$nf['name']]);
            // Keep legacy single-file columns intact for existing submissions and older templates.
            if($newFiles&&!empty($submissionId))db()->prepare("UPDATE free_submissions SET attachment_path=?,attachment_name=? WHERE id=? AND (attachment_path IS NULL OR attachment_path='')")->execute([$newFiles[0]['path'],$newFiles[0]['name'],$submissionId]);
            flash(($task['answer_mode']??'text')==='code'?'Програму надіслано викладачу. Чернетка та код збережені.':'Ответ и вложения сохранены.');redirect('free-task/'.$id);
        }
        view('special/free-task',['task'=>$task,'submission'=>$submission,'attachments'=>$attachments,'me'=>$u]);exit;
    }

    /* ---------- pronunciation helper ---------- */
    if($action==='pronounce'){
        $word=trim($_GET['word']??'');header('Content-Type: application/json; charset=utf-8');echo json_encode(['word'=>$word,'speech'=>'browser-tts'],JSON_UNESCAPED_UNICODE);exit;
    }


    /* ---------- Code Lab: sandboxed remote runtimes ---------- */
    if ($action === 'task-create' && $id) {
        require_role('teacher','admin');
        if(!can_manage_course($id,$u)) { http_response_code(403); exit('Forbidden'); }
        view('task-create',['courseId'=>$id,'me'=>$u]);exit;
    }

    if ($action === 'code-run' && $_SERVER['REQUEST_METHOD']==='POST') {
        header('Content-Type: application/json; charset=utf-8');
        if (!me()) {
            http_response_code(401);
            echo json_encode(['error'=>'Для запуску коду увійдіть до QuizSpace.'],JSON_UNESCAPED_UNICODE);
            exit;
        }
        $sentCsrf=(string)($_SERVER['HTTP_X_QUIZSPACE_CSRF']??'');
        if ($sentCsrf==='' || !hash_equals((string)($_SESSION['csrf']??''),$sentCsrf)) {
            http_response_code(419); echo json_encode(['error'=>'Сессия защиты устарела. Обновите страницу Code Lab и попробуйте снова.'],JSON_UNESCAPED_UNICODE); exit;
        }
        $raw=file_get_contents('php://input');$payload=json_decode($raw,true);
        if(!is_array($payload)){http_response_code(400);echo json_encode(['error'=>'Некоректний JSON']);exit;}
        $allowed=['python','c','cpp','java','javascript'];$lang=(string)($payload['language']??'');$source=(string)($payload['source']??'');$stdin=(string)($payload['stdin']??'');
        if(!in_array($lang,$allowed,true)||trim($source)===''||strlen($source)>100000||strlen($stdin)>100000){http_response_code(400);echo json_encode(['error'=>'Оберіть мову, введіть код до 100 КБ і stdin до 100 КБ.'],JSON_UNESCAPED_UNICODE);exit;}
        // Never pass unmistakable Java source to the JavaScript/Node runtime.
        // This server-side guard also covers stale browser caches and locked-language task editors.
        $looksLikeJava = (bool)preg_match('~(?m)^\s*import\s+(?:java|javax)\.~', $source)
            || ((bool)preg_match('~\bpublic\s+static\s+void\s+main\s*\(~', $source)
                && ((bool)preg_match('~\bSystem\s*\.\s*out\s*\.\s*(?:print|println|printf)\s*\(~', $source)
                    || (bool)preg_match('~\b(?:Scanner|BufferedReader)\s+[A-Za-z_$][A-Za-z0-9_$]*\s*=\s*new\s+(?:Scanner|BufferedReader)\b~', $source)));
        if ($lang === 'javascript' && $looksLikeJava) {
            $lang = 'java';
            header('X-QuizSpace-Language-Autodetected: java');
        }
        // Piston-compatible Java runners compile a file whose name must match
        // the public top-level class. Keep Main.java as the default template name.
        $javaFileName='Main.java';
        if($lang==='java' && preg_match('~(?m)^\s*public\s+(?:(?:abstract|final|sealed|non-sealed)\s+)*(?:class|interface|enum|record)\s+([A-Za-z_$][A-Za-z0-9_$]*)\b~', $source, $javaClassMatch)){
            $javaFileName=$javaClassMatch[1].'.java';
        }
        $provider=strtolower(trim(env('CODE_RUNNER_PROVIDER','wandbox')));
        if ($provider === 'judge0') {
            $languageIds = [
                'python' => (int)env('CODE_RUNNER_JUDGE0_LANGUAGE_PYTHON','71'),
                'c' => (int)env('CODE_RUNNER_JUDGE0_LANGUAGE_C','50'),
                'cpp' => (int)env('CODE_RUNNER_JUDGE0_LANGUAGE_CPP','54'),
                'java' => (int)env('CODE_RUNNER_JUDGE0_LANGUAGE_JAVA','62'),
                'javascript' => (int)env('CODE_RUNNER_JUDGE0_LANGUAGE_JAVASCRIPT','63'),
            ];
            $judgeBase = rtrim(trim(env('CODE_RUNNER_JUDGE0_URL','')), '/');
            $judgeToken = trim(env('CODE_RUNNER_JUDGE0_TOKEN',''));
            $judgeUser = trim(env('CODE_RUNNER_JUDGE0_USER',''));
            $pythonRunner = trim(env('CODE_RUNNER_PYTHON_URL',''));

            // Optional dedicated Python runtime. Configure it as a private Piston-compatible
            // API backed by a prebuilt image containing the approved scientific packages.
            if ($lang === 'python' && $pythonRunner !== '') {
                $pythonHeaders = "Content-Type: application/json\r\nAccept: application/json\r\n";
                $pythonToken = trim(env('CODE_RUNNER_PYTHON_TOKEN',''));
                if ($pythonToken !== '') $pythonHeaders .= "Authorization: Bearer {$pythonToken}\r\n";
                $pythonRequest = [
                    'language'=>'python',
                    'version'=>trim(env('CODE_RUNNER_PYTHON_VERSION','*')),
                    'files'=>[['name'=>'main.py','content'=>$source]],
                    'stdin'=>$stdin,'args'=>[],
                    'compile_timeout'=>8000,'run_timeout'=>8000,'run_memory_limit'=>256000000
                ];
                $pythonCtx = stream_context_create(['http'=>[
                    'method'=>'POST','header'=>$pythonHeaders,
                    'content'=>json_encode($pythonRequest,JSON_UNESCAPED_UNICODE),
                    'timeout'=>12,'ignore_errors'=>true
                ]]);
                $pythonRaw = @file_get_contents($pythonRunner,false,$pythonCtx);
                $pythonStatus = 0;
                foreach (($http_response_header ?? []) as $headerLine) {
                    if (preg_match('~HTTP/\S+\s+(\d{3})~',$headerLine,$match)) $pythonStatus=(int)$match[1];
                }
                $pythonData = $pythonRaw !== false ? json_decode($pythonRaw,true) : null;
                if ($pythonStatus < 200 || $pythonStatus >= 300 || !is_array($pythonData) || !isset($pythonData['run'])) {
                    http_response_code(502);
                    echo json_encode(['error'=>'Python runner недоступен или вернул неверный ответ. Проверьте CODE_RUNNER_PYTHON_URL и токен.'],JSON_UNESCAPED_UNICODE);
                    exit;
                }
                echo json_encode([
                    'compile'=>['output'=>(string)($pythonData['compile']['stderr']??$pythonData['compile']['output']??'')],
                    'run'=>[
                        'stdout'=>(string)($pythonData['run']['stdout']??''),
                        'stderr'=>(string)($pythonData['run']['stderr']??''),
                        'code'=>isset($pythonData['run']['code'])?(int)$pythonData['run']['code']:0
                    ]
                ],JSON_UNESCAPED_UNICODE);
                exit;
            }

            if ($judgeBase === '' || $languageIds[$lang] < 1) {
                http_response_code(500);
                echo json_encode(['error'=>'Для Judge0 задайте CODE_RUNNER_JUDGE0_URL и корректные CODE_RUNNER_JUDGE0_LANGUAGE_* ID.'],JSON_UNESCAPED_UNICODE);
                exit;
            }
            $judgeHeaders = "Content-Type: application/json\r\nAccept: application/json\r\n";
            if ($judgeToken !== '') $judgeHeaders .= "X-Auth-Token: {$judgeToken}\r\n";
            if ($judgeUser !== '') $judgeHeaders .= "X-Auth-User: {$judgeUser}\r\n";
            $judgePayload = [
                'source_code'=>$source,'language_id'=>$languageIds[$lang],'stdin'=>$stdin,
                'cpu_time_limit'=>2,'cpu_extra_time'=>1,'wall_time_limit'=>5,
                'memory_limit'=>128000,'stack_limit'=>64000,'max_processes_and_or_threads'=>30,
                'enable_per_process_and_thread_time_limit'=>false,
                'enable_per_process_and_thread_memory_limit'=>false
            ];
            $createCtx = stream_context_create(['http'=>[
                'method'=>'POST',
                'header'=>$judgeHeaders,
                'content'=>json_encode($judgePayload,JSON_UNESCAPED_UNICODE),
                'timeout'=>5,'ignore_errors'=>true
            ]]);
            $createRaw = @file_get_contents($judgeBase.'/submissions?base64_encoded=false&wait=false',$createCtx);
            $createStatus = 0;
            foreach (($http_response_header ?? []) as $headerLine) {
                if (preg_match('~HTTP/\S+\s+(\d{3})~',$headerLine,$match)) $createStatus=(int)$match[1];
            }
            $created = $createRaw !== false ? json_decode($createRaw,true) : null;
            if ($createStatus < 200 || $createStatus >= 300 || !is_array($created) || empty($created['token'])) {
                http_response_code($createStatus === 503 ? 503 : 502);
                echo json_encode(['error'=>$createStatus===503
                    ? 'Очередь исполнителя переполнена. Подождите несколько секунд и повторите запуск.'
                    : 'Judge0 недоступен или отклонил задание. Проверьте адрес, токен и ID языков.'],JSON_UNESCAPED_UNICODE);
                exit;
            }

            // Keep the existing synchronous editor contract, but poll only for a short bounded
            // period. For larger workloads a front-end async token/poll workflow is preferable.
            $submissionToken = rawurlencode((string)$created['token']);
            $fields = 'stdout,stderr,compile_output,message,status,time,memory,exit_code';
            $final = null;
            $deadline = microtime(true) + 8.0;
            do {
                usleep(250000);
                $pollCtx = stream_context_create(['http'=>[
                    'method'=>'GET','header'=>$judgeHeaders,
                    'timeout'=>3,'ignore_errors'=>true
                ]]);
                $pollRaw = @file_get_contents(
                    $judgeBase.'/submissions/'.$submissionToken.'?base64_encoded=false&fields='.rawurlencode($fields),
                    $pollCtx
                );
                $pollStatus = 0;
                foreach (($http_response_header ?? []) as $headerLine) {
                    if (preg_match('~HTTP/\S+\s+(\d{3})~',$headerLine,$match)) $pollStatus=(int)$match[1];
                }
                $polled = $pollRaw !== false ? json_decode($pollRaw,true) : null;
                if ($pollStatus < 200 || $pollStatus >= 300 || !is_array($polled)) {
                    http_response_code(502);
                    echo json_encode(['error'=>'Не удалось получить результат из Judge0. Проверьте доступность сервиса.'],JSON_UNESCAPED_UNICODE);
                    exit;
                }
                $final = $polled;
                $statusId = (int)($polled['status']['id']??0);
                if ($statusId !== 1 && $statusId !== 2) break;
            } while (microtime(true) < $deadline);

            if (in_array((int)($final['status']['id']??0),[1,2],true)) {
                http_response_code(504);
                echo json_encode(['error'=>'Программа всё ещё в очереди или выполняется. Попробуйте снова чуть позже. Для долгих заданий нужен асинхронный режим.'],JSON_UNESCAPED_UNICODE);
                exit;
            }
            $compileOut = trim((string)($final['compile_output']??''));
            $runErr = trim((string)($final['stderr']??''));
            $statusDescription = (string)($final['status']['description']??'');
            if ($statusDescription !== '' && !in_array((int)($final['status']['id']??0),[3,4],true)) {
                $runErr = trim($runErr . ($runErr !== '' ? "\n" : '') . $statusDescription);
            }
            $exitCode = isset($final['exit_code']) ? (int)$final['exit_code'] : ((int)($final['status']['id']??0)===3 ? 0 : 1);
            if ($lang === 'python' && preg_match('~No module named [\'"](?:numpy|pandas|matplotlib|scipy|sympy|sklearn|torch)[\'"]~i',$runErr)) {
                $runErr .= "\n\nЭта библиотека не установлена в текущем Python-образе. Для неё настройте отдельный Python runner с заранее установленными пакетами через CODE_RUNNER_PYTHON_URL.";
            }
            echo json_encode([
                'compile'=>['output'=>$compileOut],
                'run'=>[
                    'stdout'=>(string)($final['stdout']??''),
                    'stderr'=>$runErr,
                    'code'=>$exitCode
                ],
                'meta'=>[
                    'status'=>$statusDescription,
                    'time'=>$final['time']??null,
                    'memory'=>$final['memory']??null
                ]
            ],JSON_UNESCAPED_UNICODE);
            exit;
        }
        if($provider==='wandbox'){
            $listCtx=stream_context_create(['http'=>['method'=>'GET','timeout'=>4,'header'=>"Accept: application/json\r\n"]]);
            $listRaw=@file_get_contents('https://wandbox.org/api/list.json',false,$listCtx);
            $compilers=$listRaw!==false?json_decode($listRaw,true):null;
            $languageNames=['python'=>'Python','c'=>'C','cpp'=>'C++','java'=>'Java','javascript'=>'JavaScript'];
            $compiler=null;$firstMatchingCompiler=null;
            if(is_array($compilers)){
                foreach($compilers as $entry){
                    $candidateName=(string)($entry['name']??'');if($candidateName==='')continue;
                    $candidateLanguage=strtolower(trim((string)($entry['language']??'')));
                    if($lang==='javascript'){
                        // Wandbox lists SpiderMonkey under generic JavaScript
                        // and Node under JavaScript-c / nodejs-*; this UI is Node.js.
                        if(!preg_match('~node(?:\.js)?~i',$candidateName) && !preg_match('~javascript-c~i',$candidateLanguage))continue;
                    }elseif(strcasecmp($candidateLanguage,$languageNames[$lang])!==0)continue;
                    if($firstMatchingCompiler===null)$firstMatchingCompiler=$candidateName;
                    if(!preg_match('~(?:^|[-_])(head|trunk|experimental|snapshot)(?:$|[-_])~i',$candidateName)){$compiler=$candidateName;break;}
                }
            }
            if(!$compiler)$compiler=$firstMatchingCompiler;
            if(!$compiler){http_response_code(502);echo json_encode(['error'=>'Wandbox не повернув доступний компілятор для цієї мови. Спробуйте пізніше.']);exit;}
            $runner=trim(env('CODE_RUNNER_URL','https://wandbox.org/api/compile.json'));
            // Wandbox fixes the Java source filename to prog.java and launches
            // the prog class. Rename the entry class in a token-aware way so
            // ordinary examples such as `public class Main` compile and run.
            $wandboxSource=$source;
            if($lang==='java'){
                if(preg_match('~(?m)^\s*package\s+[A-Za-z_$][A-Za-z0-9_$.]*\s*;~',$wandboxSource)){
                    http_response_code(400);
                    echo json_encode(['error'=>'Wandbox Code Lab supports a single Java file in the default package. Remove the package declaration or use a Piston/Judge0 runner for packaged projects.'],JSON_UNESCAPED_UNICODE);
                    exit;
                }
                $entryClass=null;
                if(preg_match('~(?m)^\s*public\s+(?:(?:abstract|final|sealed|non-sealed)\s+)*(?:class|record)\s+([A-Za-z_$][A-Za-z0-9_$]*)\b~',$wandboxSource,$classMatch)){
                    $entryClass=$classMatch[1];
                }elseif(preg_match('~(?m)^\s*(?:(?:abstract|final|sealed|non-sealed)\s+)*class\s+(Main)\b~',$wandboxSource,$classMatch)){
                    $entryClass=$classMatch[1];
                }elseif(preg_match('~(?m)^\s*(?:(?:abstract|final|sealed|non-sealed)\s+)*class\s+([A-Za-z_$][A-Za-z0-9_$]*)\b~',$wandboxSource,$classMatch)){
                    $entryClass=$classMatch[1];
                }
                if($entryClass!==null && $entryClass!=='prog'){
                    // Keep comments and string/character/text-block literals intact.
                    $parts=preg_split('~("{3}[\s\S]*?"{3}|/\*[\s\S]*?\*/|//[^\r\n]*|"(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\')~',$wandboxSource,-1,PREG_SPLIT_DELIM_CAPTURE);
                    if(is_array($parts)){
                        $identifierPattern='~(?<![A-Za-z0-9_$])'.preg_quote($entryClass,'~').'(?![A-Za-z0-9_$])~';
                        foreach($parts as $partIndex=>$part){
                            if(($partIndex%2)===0)$parts[$partIndex]=preg_replace($identifierPattern,'prog',$part);
                        }
                        $wandboxSource=implode('',$parts);
                    }
                }
            }
            $request=['compiler'=>$compiler,'code'=>$wandboxSource,'stdin'=>$stdin,'options'=>'','compiler-option-raw'=>'','runtime-option-raw'=>'','save'=>false];
            $headers="Content-Type: application/json\r\nAccept: application/json\r\n";
            $ctx=stream_context_create(['http'=>['method'=>'POST','header'=>$headers,'content'=>json_encode($request,JSON_UNESCAPED_UNICODE),'timeout'=>12,'ignore_errors'=>true]]);
            $result=@file_get_contents($runner,false,$ctx);$status=0;foreach(($http_response_header??[]) as $h){if(preg_match('~HTTP/\\S+\\s+(\\d{3})~',$h,$m))$status=(int)$m[1];}
            if($result===false||$status<200||$status>=300){http_response_code(502);echo json_encode(['error'=>'Wandbox недоступний (HTTP '.($status?:'network').'). Перевірте доступ HTTPS із сервера або задайте власний runner.']);exit;}
            $wand=json_decode($result,true);if(!is_array($wand)){http_response_code(502);echo json_encode(['error'=>'Runner повернув некоректну відповідь.']);exit;}
            $compileOutput=trim((string)($wand['compiler_error']??'')."\n".(string)($wand['compiler_message']??''));
            $programOutput=(string)($wand['program_output']??'');$programError=(string)($wand['program_error']??'');
            if($lang==='java' && preg_match('~(?:Node\.js|/prog\.js|Cannot use import statement outside a module)~i',$programError)){
                http_response_code(502);
                echo json_encode(['error'=>'Ошибка конфигурации исполнителя: Java-запрос был передан в среду Node.js. Проверьте CODE_RUNNER_PROVIDER и сопоставление Java runtime на сервере. Исходный код Java не изменён.'],JSON_UNESCAPED_UNICODE);
                exit;
            }
            // A crun/OCI clone failure is a runner/container fault, not an error in the submitted source.
            $infraPattern='~catatonit|OCI runtime error|resource temporarily unavailable|crun\s*:\s*clone|failed to exec pid1|cannot allocate memory|unable to create.*(process|thread|namespace)~i';
            if(preg_match($infraPattern,$compileOutput."\n".$programError)){
                // First retry another available compiler image for the same language.
                if(is_array($compilers)){
                    $alternateAttempts=0;
                    foreach($compilers as $alternate){
                        if(strcasecmp((string)($alternate['language']??''),$languageNames[$lang])!==0)continue;
                        $altName=(string)($alternate['name']??'');if($altName===''||$altName===$compiler)continue;
                        // Only one alternate compile attempt; never loop through every compiler on a busy runner.
                        if(preg_match('~(?:^|[-_])(head|trunk|experimental|snapshot)(?:$|[-_])~i',$altName))continue;
                        if($alternateAttempts>=1)break;$alternateAttempts++;
                        $altReq=['compiler'=>$altName,'code'=>$wandboxSource,'stdin'=>$stdin,'options'=>'','compiler-option-raw'=>'','runtime-option-raw'=>'','save'=>false];
                        $altCtx=stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: application/json\r\nAccept: application/json\r\n",'content'=>json_encode($altReq,JSON_UNESCAPED_UNICODE),'timeout'=>7,'ignore_errors'=>true]]);
                        $altRaw=@file_get_contents($runner,false,$altCtx);$altStatus=0;foreach(($http_response_header??[]) as $ah){if(preg_match('~HTTP/\S+\s+(\d{3})~',$ah,$am))$altStatus=(int)$am[1];}
                        $altData=$altRaw!==false?json_decode($altRaw,true):null;if(!is_array($altData)||$altStatus<200||$altStatus>=300)continue;
                        $altCompile=trim((string)($altData['compiler_error']??'')."\n".(string)($altData['compiler_message']??''));$altError=(string)($altData['program_error']??'');
                        if(!preg_match($infraPattern,$altCompile."\n".$altError)){echo json_encode(['compile'=>['output'=>$altCompile],'run'=>['stdout'=>(string)($altData['program_output']??''),'stderr'=>$altError,'code'=>isset($altData['status'])?(int)$altData['status']:0]],JSON_UNESCAPED_UNICODE);exit;}
                    }
                }
                // Optional, explicitly configured Piston-compatible backup. The public endpoint
                // is not a free unauthenticated fallback anymore; never waste time calling it implicitly.
                $piston=trim(env('CODE_RUNNER_FALLBACK_URL',''));
                $fallbackToken=trim(env('CODE_RUNNER_FALLBACK_TOKEN',env('CODE_RUNNER_TOKEN','')));
                $extensions=['python'=>'py','c'=>'c','cpp'=>'cpp','java'=>'java','javascript'=>'js'];
                $pd=null;$ps=0;
                if($piston!==''){
                    $pistonHeaders="Content-Type: application/json\r\nAccept: application/json\r\n";
                    if($fallbackToken!=='')$pistonHeaders.="Authorization: Bearer {$fallbackToken}\r\n";
                    $pr=['language'=>$lang,'version'=>'*','files'=>[['name'=>$lang==='java'?$javaFileName:'main.'.$extensions[$lang],'content'=>$source]],'stdin'=>$stdin,'args'=>[],'compile_timeout'=>8000,'run_timeout'=>8000,'run_memory_limit'=>128000000];
                    $pc=stream_context_create(['http'=>['method'=>'POST','header'=>$pistonHeaders,'content'=>json_encode($pr,JSON_UNESCAPED_UNICODE),'timeout'=>8,'ignore_errors'=>true]]);
                    $prRaw=@file_get_contents($piston,false,$pc);foreach(($http_response_header??[]) as $hh){if(preg_match('~HTTP/\S+\s+(\d{3})~',$hh,$mm))$ps=(int)$mm[1];}
                    $candidate=$prRaw!==false?json_decode($prRaw,true):null;
                    if(is_array($candidate)&&$ps>=200&&$ps<300&&isset($candidate['run'])&&!preg_match($infraPattern,(string)($candidate['compile']['stderr']??'')."\n".(string)($candidate['run']['stderr']??'')))$pd=$candidate;
                }
                if(is_array($pd)){echo json_encode(['compile'=>['output'=>(string)($pd['compile']['stderr']??$pd['compile']['output']??'')],'run'=>['stdout'=>(string)($pd['run']['stdout']??''),'stderr'=>(string)($pd['run']['stderr']??''),'code'=>isset($pd['run']['code'])?(int)$pd['run']['code']:0]],JSON_UNESCAPED_UNICODE);exit;}
                http_response_code(502);$msg='Среда запуска не смогла создать контейнер (OCI/crun). Это инфраструктурная ошибка, а не ошибка вашего кода. Повторный запуск на другом компиляторе не помог.';if($piston==='')$msg.=' Для автоматического резерва задайте CODE_RUNNER_FALLBACK_URL для собственного или авторизованного Piston-compatible сервиса.';else $msg.=' Настроенный резервный runner также не выполнил код; проверьте его статус и токен.';echo json_encode(['error'=>$msg],JSON_UNESCAPED_UNICODE);exit;
            }
            $normalized=['compile'=>['output'=>trim($compileOutput)],'run'=>['stdout'=>$programOutput,'stderr'=>$programError,'code'=>isset($wand['status'])?(int)$wand['status']:0]];
            echo json_encode($normalized,JSON_UNESCAPED_UNICODE);exit;
        }
        // Optional Piston-compatible endpoint, when a private runner is configured.
        $runner=trim(env('CODE_RUNNER_URL',''));$token=trim(env('CODE_RUNNER_TOKEN',''));
        if($runner===''){http_response_code(500);echo json_encode(['error'=>'Не настроен CODE_RUNNER_URL. Укажите адрес собственного или авторизованного runner; публичный Piston больше не принимает анонимные запросы.'],JSON_UNESCAPED_UNICODE);exit;}
        $extensions=['python'=>'py','c'=>'c','cpp'=>'cpp','java'=>'java','javascript'=>'js'];
        $request=['language'=>$lang,'version'=>trim(env('CODE_RUNNER_VERSION','*')),'files'=>[['name'=>$lang==='java'?$javaFileName:'main.'.$extensions[$lang],'content'=>$source]],'stdin'=>$stdin,'args'=>[],'compile_timeout'=>10000,'run_timeout'=>10000,'run_memory_limit'=>128000000];
        $headers="Content-Type: application/json\r\nAccept: application/json\r\n";if($token!=='')$headers.="Authorization: Bearer {$token}\r\n";
        $ctx=stream_context_create(['http'=>['method'=>'POST','header'=>$headers,'content'=>json_encode($request,JSON_UNESCAPED_UNICODE),'timeout'=>12,'ignore_errors'=>true]]);
        $result=@file_get_contents($runner,false,$ctx);$status=0;foreach(($http_response_header??[]) as $h){if(preg_match('~HTTP/\\S+\\s+(\\d{3})~',$h,$m))$status=(int)$m[1];}
        $infraPattern='~catatonit|OCI runtime error|resource temporarily unavailable|crun\s*:\s*clone|failed to exec pid1|cannot allocate memory|unable to create.*(process|thread|namespace)~i';
        $runnerDecoded=$result!==false?json_decode($result,true):null;
        $runnerInfraText=(string)($runnerDecoded['compile']['stderr']??'')."\n".(string)($runnerDecoded['run']['stderr']??'');
        if($result!==false && $status>=200 && $status<300 && is_array($runnerDecoded) && preg_match($infraPattern,$runnerInfraText) && $provider!=='wandbox'){
            $languageNames=['python'=>'Python','c'=>'C','cpp'=>'C++','java'=>'Java','javascript'=>'JavaScript'];
            $listRaw=@file_get_contents('https://wandbox.org/api/list.json',false,stream_context_create(['http'=>['method'=>'GET','timeout'=>4,'header'=>"Accept: application/json\r\n"]]));$compilers=$listRaw!==false?json_decode($listRaw,true):null;$compiler=null;
            if(is_array($compilers))foreach($compilers as $entry){$name=(string)($entry['name']??'');$entryLanguage=strtolower(trim((string)($entry['language']??'')));$match=$lang==='javascript'?(preg_match('~node(?:\.js)?~i',$name)||preg_match('~javascript-c~i',$entryLanguage)):strcasecmp($entryLanguage,$languageNames[$lang])===0;if($match&&$name!==''){$compiler=$name;break;}}
            if($compiler){$wbReq=['compiler'=>$compiler,'code'=>$source,'stdin'=>$stdin,'options'=>'','compiler-option-raw'=>'','runtime-option-raw'=>'','save'=>false];$wbCtx=stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: application/json\r\nAccept: application/json\r\n",'content'=>json_encode($wbReq,JSON_UNESCAPED_UNICODE),'timeout'=>10,'ignore_errors'=>true]]);$wbRaw=@file_get_contents('https://wandbox.org/api/compile.json',false,$wbCtx);$wbStatus=0;foreach(($http_response_header??[]) as $hh){if(preg_match('~HTTP/\S+\s+(\d{3})~',$hh,$mm))$wbStatus=(int)$mm[1];}if($wbRaw!==false&&$wbStatus>=200&&$wbStatus<300){$w=json_decode($wbRaw,true);if(is_array($w)&&!preg_match($infraPattern,(string)($w['compiler_error']??'')."\n".(string)($w['program_error']??''))){echo json_encode(['compile'=>['output'=>trim((string)($w['compiler_error']??'')."\n".(string)($w['compiler_message']??''))],'run'=>['stdout'=>(string)($w['program_output']??''),'stderr'=>(string)($w['program_error']??''),'code'=>isset($w['status'])?(int)$w['status']:0]],JSON_UNESCAPED_UNICODE);exit;}}}
            // The backup is opt-in: configure a private/authorized Piston-compatible service.
            $piston=trim(env('CODE_RUNNER_FALLBACK_URL',''));$fallbackToken=trim(env('CODE_RUNNER_FALLBACK_TOKEN',env('CODE_RUNNER_TOKEN','')));
            $extensions=['python'=>'py','c'=>'c','cpp'=>'cpp','java'=>'java','javascript'=>'js'];$pd=null;$ps=0;
            if($piston!==''){$pistonHeaders="Content-Type: application/json\r\nAccept: application/json\r\n";if($fallbackToken!=='')$pistonHeaders.="Authorization: Bearer {$fallbackToken}\r\n";$pr=['language'=>$lang,'version'=>'*','files'=>[['name'=>$lang==='java'?$javaFileName:'main.'.$extensions[$lang],'content'=>$source]],'stdin'=>$stdin,'args'=>[],'compile_timeout'=>8000,'run_timeout'=>8000,'run_memory_limit'=>128000000];$pc=stream_context_create(['http'=>['method'=>'POST','header'=>$pistonHeaders,'content'=>json_encode($pr,JSON_UNESCAPED_UNICODE),'timeout'=>8,'ignore_errors'=>true]]);$prRaw=@file_get_contents($piston,false,$pc);foreach(($http_response_header??[]) as $hh){if(preg_match('~HTTP/\S+\s+(\d{3})~',$hh,$mm))$ps=(int)$mm[1];}$pd=$prRaw!==false?json_decode($prRaw,true):null;if(is_array($pd)&&$ps>=200&&$ps<300&&isset($pd['run'])&&!preg_match($infraPattern,(string)($pd['compile']['stderr']??'')."\n".(string)($pd['run']['stderr']??''))){echo json_encode(['compile'=>['output'=>(string)($pd['compile']['stderr']??$pd['compile']['output']??'')],'run'=>['stdout'=>(string)($pd['run']['stdout']??''),'stderr'=>(string)($pd['run']['stderr']??''),'code'=>isset($pd['run']['code'])?(int)$pd['run']['code']:0]],JSON_UNESCAPED_UNICODE);exit;}}
            http_response_code(502);$msg='Сбой среды запуска (OCI/crun) в основном и резервном runner. Ошибка возникает до исполнения исходного кода.';if($piston==='')$msg.=' Укажите CODE_RUNNER_FALLBACK_URL для собственного или авторизованного резервного сервиса.';echo json_encode(['error'=>$msg],JSON_UNESCAPED_UNICODE);exit;
        }
        if(($result===false||$status<200||$status>=300) && $status===401 && $provider!=='wandbox'){
            // Public Piston deployments may reject unauthenticated/expired tokens. Fall back to Wandbox.
            $listRaw=@file_get_contents('https://wandbox.org/api/list.json',false,stream_context_create(['http'=>['method'=>'GET','timeout'=>4,'header'=>"Accept: application/json\r\n"]]));
            $compilers=$listRaw!==false?json_decode($listRaw,true):null;$languageNames=['python'=>'Python','c'=>'C','cpp'=>'C++','java'=>'Java','javascript'=>'JavaScript'];$compiler=null;
            if(is_array($compilers))foreach($compilers as $entry){$name=(string)($entry['name']??'');$entryLanguage=strtolower(trim((string)($entry['language']??'')));$match=$lang==='javascript'?(preg_match('~node(?:\.js)?~i',$name)||preg_match('~javascript-c~i',$entryLanguage)):strcasecmp($entryLanguage,$languageNames[$lang])===0;if($match&&$name!==''){$compiler=$name;break;}}
            if($compiler){$wbReq=['compiler'=>$compiler,'code'=>$source,'stdin'=>$stdin,'options'=>'','compiler-option-raw'=>'','runtime-option-raw'=>'','save'=>false];$wbCtx=stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: application/json\r\nAccept: application/json\r\n",'content'=>json_encode($wbReq,JSON_UNESCAPED_UNICODE),'timeout'=>10,'ignore_errors'=>true]]);$wbRaw=@file_get_contents('https://wandbox.org/api/compile.json',false,$wbCtx);$wbStatus=0;foreach(($http_response_header??[]) as $h){if(preg_match('~HTTP/\\S+\\s+(\\d{3})~',$h,$m))$wbStatus=(int)$m[1];}if($wbRaw!==false&&$wbStatus>=200&&$wbStatus<300){$w=json_decode($wbRaw,true);if(is_array($w)){echo json_encode(['compile'=>['output'=>trim((string)($w['compiler_error']??'')."\n".(string)($w['compiler_message']??''))],'run'=>['stdout'=>(string)($w['program_output']??''),'stderr'=>(string)($w['program_error']??''),'code'=>isset($w['status'])?(int)$w['status']:0]],JSON_UNESCAPED_UNICODE);exit;}}}
        }
        if($result===false||$status<200||$status>=300){http_response_code(502);$hint=$status===401?'Sandbox відхилив запит (HTTP 401); автоматичний резервний запуск також не спрацював. Перевірте доступ сервера до Wandbox.':'Runner недоступний (HTTP '.($status?:'network').'). Перевірте CODE_RUNNER_URL, доступ HTTPS та журнал сервера.';echo json_encode(['error'=>$hint]);exit;}
        echo $result;exit;
    }

    if ($action === 'code-lab') {
        require_login();
        view('code-lab', ['me'=>$u]);
        exit;
    }

    http_response_code(404); exit('Страница не найдена');
} catch(Throwable $e) {
    quizspace_log_failure('request-'.$action, $e, ['stage'=>'router_or_handler', 'task_id'=>$id]);
    $isUploadError = $e instanceof QuizSpaceUploadException;
    http_response_code($isUploadError ? 422 : 500);
    $debug = env('APP_DEBUG', 'false') === 'true';
    $message = $isUploadError ? $e->getMessage() : ($debug ? $e->getMessage() : 'Внутренняя ошибка приложения. Проверьте .env, доступ к базе данных и PHP Error Log в панели хостинга.');
    $heading = $isUploadError ? 'Не вдалося завантажити зображення' : 'Ошибка приложения';
    echo '<!doctype html><meta charset="utf-8"><link rel="stylesheet" href="'.e(base_url().'/public/css/style.css').'"><main class="container"><div class="card error-card"><h1>'.e($heading).'</h1><p>'.e($message).'</p><p><a class="btn ghost" href="javascript:history.back()">Повернутися до форми</a> <a class="btn ghost" href="'.e(url('home')).'">На головну</a></p></div></main>';
}
