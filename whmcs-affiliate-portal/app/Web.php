<?php
declare(strict_types=1);

final class Web
{
    private static ?PDO $pdo = null;
    private static string $prefix = '';

    public static function run(): void
    {
        $uri = '/' . trim((string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'), '/');
        if ($uri === '//') $uri = '/';

        if ($uri === '/install' || str_starts_with($uri, '/install/')) {
            require BASE_PATH . '/install/index.php';
            return;
        }
        if (!app_is_installed()) {
            header('Location: /install');
            return;
        }

        $cfg = app_config();
        if (!$cfg) {
            http_response_code(500);
            exit('Missing config');
        }
        date_default_timezone_set($cfg['app']['timezone'] ?? 'Asia/Dhaka');

        try {
            if (preg_match('#^/go/([A-Za-z0-9_-]{3,80})$#', $uri, $m)) { AdvancedAffiliate::redirect($cfg, $m[1]); return; }
            if ($uri === '/brand.css') { LandingPage::brandCss($cfg); return; }
            if ($uri === '/') { LandingPage::render($cfg); return; }
            if ($uri === '/admin/login') { self::login($cfg); return; }
            if ($uri === '/admin/logout') { self::logout(); return; }

            if (str_starts_with($uri, '/admin')) {
                $admin = self::admin($cfg);
                if ($uri === '/admin') { self::dashboard($cfg, $admin); return; }
                if ($uri === '/admin/branding') { BrandingAdmin::run($cfg, $admin); return; }
                if ($uri === '/admin/manage') { AdminWorkflow::run($cfg, $admin); return; }
                if ($uri === '/admin/proof') { AdminWorkflow::servePaymentProof($cfg, (int)$admin['id'], (int)($_GET['id'] ?? 0)); return; }
                if ($uri === '/admin/updates') { self::updates($cfg, $admin); return; }
                if ($uri === '/admin/services') { self::services($cfg, $admin); return; }
                if ($uri === '/admin/whmcs') { self::whmcs($cfg); return; }
                if (in_array($uri, ['/admin/advanced-affiliates','/admin/affiliate-levels','/admin/affiliate-coupons','/admin/affiliate-links','/admin/affiliate-targets','/admin/affiliate-tasks'], true)) { AdvancedAffiliate::admin($cfg, $admin, $uri); return; }
                if ($uri === '/admin/affiliates') { self::affiliates($cfg, $admin); return; }
                if ($uri === '/admin/commissions') { self::commissions($cfg, $admin); return; }
                if ($uri === '/admin/withdrawals') { self::withdrawals($cfg, $admin); return; }
            }

            if ($uri === '/affiliate/register') { self::affiliateRegister($cfg); return; }
            if ($uri === '/affiliate/login') { self::affiliateLogin($cfg); return; }
            if ($uri === '/affiliate/logout') { self::affiliateLogout(); return; }
            if (str_starts_with($uri, '/affiliate')) {
                $affiliate = self::affiliateAuth($cfg);
                if (in_array($uri, ['/affiliate/links','/affiliate/coupons','/affiliate/team','/affiliate/targets','/affiliate/tasks'], true)) { AdvancedAffiliate::member($cfg, $affiliate, $uri); return; }
                if ($uri === '/affiliate/dashboard') { self::affiliateDashboard($cfg, $affiliate); return; }
            }

            http_response_code(404);
            self::page('Page not found', '<section class="card"><p>The page you requested could not be found.</p><a href="/admin">Return to dashboard</a></section>');
        } catch (Throwable $e) {
            Logger::log('app', 'error', $e->getMessage());
            http_response_code(500);
            self::page('Something went wrong', '<section class="card"><p>An unexpected error occurred. Check the private application logs.</p></section>');
        }
    }

    private static function db(array $c): PDO
    {
        if (self::$pdo === null) {
            self::$pdo = Db::connect($c['db']);
            self::$prefix = $c['db']['prefix'];
        }
        return self::$pdo;
    }

    private static function session(): void
    {
        app_start_session('aff_admin');
        if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }

    private static function csrf(): string
    {
        return '<input type="hidden" name="_csrf" value="' . h($_SESSION['csrf']) . '">';
    }

    private static function ok(): bool
    {
        return isset($_POST['_csrf'], $_SESSION['csrf']) && hash_equals($_SESSION['csrf'], (string) $_POST['_csrf']);
    }

    private static function page(string $title, string $body, string $nav = ''): void
    {
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>' . h($title) . '</title><link rel="stylesheet" href="/assets/admin.css">' . (str_starts_with((string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'), '/affiliate') ? '<link rel="stylesheet" href="/assets/affiliate.css">' : '') . '</head><body>' . $nav . '<main class="wrap"><div class="page-heading"><div><span class="eyebrow">WHMCS AFFILIATE PORTAL</span><h1>' . h($title) . '</h1></div></div>' . $body . '</main></body></html>';
    }

    private static function nav(array $a): string
    {
        $links = [
            '/admin' => 'Overview',
            '/admin/branding' => 'Branding',
            '/admin/affiliates' => 'Affiliates',
            '/admin/advanced-affiliates' => 'Partner tools',
            '/admin/services' => 'Services',
            '/admin/manage' => 'Manage workflows',
            '/admin/commissions' => 'Commissions',
            '/admin/withdrawals' => 'Withdrawals',
            '/admin/whmcs' => 'WHMCS settings',
            '/admin/updates' => 'Updates',
        ];
        $html = '<header class="top"><a class="brand" href="/admin"><span class="brand-mark">R</span><span>Affiliate<span class="brand-light">Portal</span></span></a><nav>';
        foreach ($links as $url => $label) {
            $active = (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) === $url) ? ' aria-current="page"' : '';
            $html .= '<a href="' . $url . '"' . $active . '>' . h($label) . '</a>';
        }
        $html .= '</nav><form method="post" action="/admin/logout">' . self::csrf() . '<button class="logout">Sign out</button></form></header>';
        return $html;
    }

    private static function login(array $cfg): void
    {
        self::session();
        $pdo = self::db($cfg);
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!self::ok()) {
                $error = 'Your session expired. Please try again.';
            } else {
                $identity = trim((string) ($_POST['username'] ?? ''));
                $password = (string) ($_POST['password'] ?? '');
                $stmt = $pdo->prepare('SELECT * FROM `' . self::$prefix . 'admins` WHERE (username = ? OR email = ?) AND status = "active" LIMIT 1');
                $stmt->execute([$identity, $identity]);
                $admin = $stmt->fetch();
                if ($admin && password_verify($password, $admin['password_hash'])) {
                    session_regenerate_id(true);
                    $_SESSION['admin_id'] = (int) $admin['id'];
                    $_SESSION['csrf'] = bin2hex(random_bytes(32));
                    header('Location: /admin');
                    return;
                }
                $error = 'Invalid username/email or password.';
            }
        }

        $body = '<section class="login-shell"><div class="login-intro"><span class="eyebrow">SECURE ADMIN ACCESS</span><h2>Welcome back.</h2><p>Sign in to manage your affiliate programme.</p></div><form method="post" class="card login-card">' . self::csrf();
        if ($error !== '') $body .= '<div class="alert err">' . h($error) . '</div>';
        $body .= '<label>Username or email<input name="username" autocomplete="username" required></label><label>Password<input type="password" name="password" autocomplete="current-password" required></label><button class="btn btn-wide">Sign in securely</button></form></section>';
        self::page('Administrator sign in', $body);
    }

    private static function logout(): void
    {
        self::session();
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && self::ok()) {
            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $params = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'] ?? '', (bool) $params['secure'], (bool) $params['httponly']);
            }
            session_destroy();
        }
        header('Location: /admin/login');
    }

    private static function admin(array $cfg): array
    {
        self::session();
        $id = (int) ($_SESSION['admin_id'] ?? 0);
        $stmt = self::db($cfg)->prepare('SELECT id, full_name, role, status FROM `' . self::$prefix . 'admins` WHERE id = ?');
        $stmt->execute([$id]);
        $admin = $stmt->fetch();
        if (!$admin || $admin['status'] !== 'active') {
            header('Location: /admin/login');
            exit;
        }
        return $admin;
    }

    private static function scalar(PDO $pdo, string $sql): string
    {
        return (string) $pdo->query($sql)->fetchColumn();
    }

    private static function dashboard(array $cfg, array $admin): void
    {
        $pdo = self::db($cfg);
        $p = self::$prefix;
        $stats = [
            ['Affiliates', self::scalar($pdo, 'SELECT COUNT(*) FROM `' . $p . 'affiliates`'), 'Registered partners'],
            ['Referred clients', self::scalar($pdo, 'SELECT COUNT(*) FROM `' . $p . 'referred_clients`'), 'Attributed customers'],
            ['Commissions', self::scalar($pdo, 'SELECT COUNT(*) FROM `' . $p . 'commissions`'), 'Recorded commission entries'],
            ['Pending payouts', self::scalar($pdo, 'SELECT COUNT(*) FROM `' . $p . 'withdrawals` WHERE status = "pending"'), 'Awaiting admin review'],
        ];
        $whmcs = Db::getSetting($pdo, $p, 'whmcs_status') ?? 'Not configured';
        $body = '<section class="welcome"><div><span class="eyebrow">ADMIN OVERVIEW</span><h2>Good to see you, ' . h((string) $admin['full_name']) . '</h2><p>Here is the current activity recorded in your affiliate portal.</p></div><span class="version">Version ' . h(APP_VERSION) . '</span></section><section class="stat-grid">';
        foreach ($stats as [$label, $value, $hint]) {
            $body .= '<article class="stat-card"><span>' . h($label) . '</span><strong>' . h($value) . '</strong><small>' . h($hint) . '</small></article>';
        }
        $body .= '</section><section class="grid-two"><article class="card"><div class="card-heading"><div><span class="eyebrow">INTEGRATION</span><h3>WHMCS connection</h3></div><span class="status ' . ($whmcs === 'connected' ? 'good' : 'neutral') . '">' . h(ucfirst($whmcs)) . '</span></div><p class="muted">Manage the API connection used by the portal.</p><a class="text-link" href="/admin/whmcs">Open integration settings →</a></article><article class="card"><span class="eyebrow">QUICK ACCESS</span><h3>Programme management</h3><div class="quick-links"><a href="/admin/affiliates">Review affiliates <span>→</span></a><a href="/admin/services">Track referred services <span>→</span></a><a href="/admin/manage">Manage approvals, rules & payouts <span>→</span></a><a href="/admin/commissions">View commissions <span>→</span></a><a href="/admin/withdrawals">Review withdrawals <span>→</span></a></div></article></section>';
        self::page('Dashboard', $body, self::nav($admin));
    }

    private static function tablePage(string $title, string $intro, array $headers, array $rows, array $admin): void
    {
        $body = '<section class="card table-card"><div class="table-intro"><p class="muted">' . h($intro) . '</p><span class="count">' . count($rows) . ' latest records</span></div><div class="table-scroll"><table><thead><tr>';
        foreach ($headers as $header) $body .= '<th>' . h($header) . '</th>';
        $body .= '</tr></thead><tbody>';
        if (!$rows) $body .= '<tr><td class="empty" colspan="' . count($headers) . '">No records found yet.</td></tr>';
        foreach ($rows as $row) {
            $body .= '<tr>';
            foreach ($row as $cell) $body .= '<td>' . $cell . '</td>';
            $body .= '</tr>';
        }
        $body .= '</tbody></table></div></section>';
        self::page($title, $body, self::nav($admin));
    }

    private static function affiliates(array $cfg, array $admin): void
    {
        $p = self::$prefix;
        $stmt = self::db($cfg)->query('SELECT id, public_ref, full_name, email, referral_code, status, created_at FROM `' . $p . 'affiliates` ORDER BY id DESC LIMIT 100');
        $rows = [];
        foreach ($stmt->fetchAll() as $r) {
            $status = '<span class="status ' . ($r['status'] === 'active' ? 'good' : 'neutral') . '">' . h(ucfirst($r['status'])) . '</span>';
            $rows[] = ['<strong>' . h($r['full_name']) . '</strong><small class="subline">' . h($r['email']) . '</small>', '<code>' . h($r['public_ref']) . '</code>', '<code>' . h($r['referral_code']) . '</code>', $status, h(date('d M Y', strtotime($r['created_at'])))];
        }
        self::tablePage('Affiliates', 'Partner accounts registered in the portal.', ['Affiliate', 'Reference', 'Referral code', 'Status', 'Joined'], $rows, $admin);
    }


    private static function services(array $cfg, array $admin): void
    {
        $p = self::$prefix;
        $sql = 'SELECT s.service_name,s.domain_name,s.service_type,s.whmcs_status,s.display_status,s.registration_date,s.next_due_date,s.last_renewal_date,s.renewal_count,a.full_name,c.client_ref FROM `'.$p.'client_services` s JOIN `'.$p.'affiliates` a ON a.id=s.affiliate_id JOIN `'.$p.'referred_clients` c ON c.id=s.referred_client_id ORDER BY s.next_due_date ASC LIMIT 250';
        $rows=[];
        foreach(self::db($cfg)->query($sql)->fetchAll() as $r) {
            $rows[]=[h($r['full_name']),'<strong>'.h($r['service_name']).'</strong><small class="subline">'.h($r['domain_name']??'').'</small>',h($r['service_type']),h($r['client_ref']),h($r['registration_date']??'—'),h($r['next_due_date']??'—'),h($r['last_renewal_date']??'—'),(int)$r['renewal_count'], '<span class="status neutral">'.h(ucwords(str_replace('_',' ',$r['display_status']))).'</span>'];
        }
        self::tablePage('Referred services','Service lifecycle records for attributed WHMCS clients. Data appears after the WHMCS service sync is configured.',['Affiliate','Service / domain','Type','Client ref','Registered','Next due','Last renewal','Renewals','Status'],$rows,$admin);
    }

    private static function commissions(array $cfg, array $admin): void
    {
        $p = self::$prefix;
        $sql = 'SELECT c.id, a.full_name, c.commission_type, c.base_amount, c.amount, c.currency, c.status, c.created_at FROM `' . $p . 'commissions` c JOIN `' . $p . 'affiliates` a ON a.id = c.affiliate_id ORDER BY c.id DESC LIMIT 100';
        $rows = [];
        foreach (self::db($cfg)->query($sql)->fetchAll() as $r) {
            $rows[] = ['#' . (int) $r['id'], h($r['full_name']), h(ucwords(str_replace('_', ' ', $r['commission_type']))), h(number_format((float) $r['base_amount'], 2) . ' ' . $r['currency']), '<strong>' . h(number_format((float) $r['amount'], 2) . ' ' . $r['currency']) . '</strong>', '<span class="status neutral">' . h(ucwords(str_replace('_', ' ', $r['status']))) . '</span>', h(date('d M Y', strtotime($r['created_at'])))];
        }
        self::tablePage('Commissions', 'Latest commission records. This screen is read-only in this release.', ['ID', 'Affiliate', 'Type', 'Order value', 'Commission', 'Status', 'Created'], $rows, $admin);
    }

    private static function withdrawals(array $cfg, array $admin): void
    {
        $p = self::$prefix;
        $sql = 'SELECT w.id, a.full_name, w.method, w.account_number, w.amount, w.currency, w.status, w.requested_at FROM `' . $p . 'withdrawals` w JOIN `' . $p . 'affiliates` a ON a.id = w.affiliate_id ORDER BY w.id DESC LIMIT 100';
        $rows = [];
        foreach (self::db($cfg)->query($sql)->fetchAll() as $r) {
            $rows[] = ['#' . (int) $r['id'], h($r['full_name']), h(strtoupper($r['method'])), '<code>' . h($r['account_number']) . '</code>', '<strong>' . h(number_format((float) $r['amount'], 2) . ' ' . $r['currency']) . '</strong>', '<span class="status ' . ($r['status'] === 'paid' ? 'good' : 'neutral') . '">' . h(ucfirst($r['status'])) . '</span>', h(date('d M Y', strtotime($r['requested_at'])))];
        }
        self::tablePage('Withdrawals', 'Latest payout requests. Approvals and payments remain disabled until the accounting workflow is fully verified.', ['ID', 'Affiliate', 'Method', 'Account', 'Amount', 'Status', 'Requested'], $rows, $admin);
    }


    private static function affiliateSession(): void
    {
        app_start_session('aff_member');
        if (empty($_SESSION['affiliate_csrf'])) $_SESSION['affiliate_csrf'] = bin2hex(random_bytes(32));
    }

    private static function affiliateCsrf(): string
    {
        return '<input type="hidden" name="_csrf" value="'.h($_SESSION['affiliate_csrf']).'">';
    }

    private static function affiliatePostValid(): bool
    {
        return isset($_POST['_csrf'], $_SESSION['affiliate_csrf'])
            && hash_equals($_SESSION['affiliate_csrf'], (string) $_POST['_csrf']);
    }

    private static function affiliateAuth(array $cfg): array
    {
        self::affiliateSession();
        $id = (int) ($_SESSION['affiliate_id'] ?? 0);
        $stmt = self::db($cfg)->prepare('SELECT id,public_ref,full_name,email,phone,referral_code,status,created_at FROM `'.self::$prefix.'affiliates` WHERE id=? LIMIT 1');
        $stmt->execute([$id]);
        $affiliate = $stmt->fetch();
        if (!$affiliate || $affiliate['status'] !== 'active') {
            unset($_SESSION['affiliate_id']);
            header('Location: /affiliate/login');
            exit;
        }
        return $affiliate;
    }

    /**
     * File-backed, per-IP throttle for public affiliate authentication endpoints.
     * Raw IP addresses are never written to disk. The lock prevents concurrent
     * requests from bypassing the limit on shared cPanel hosting.
     */
    private static function allowAffiliateAttempt(string $scope, int $maximum, int $windowSeconds): bool
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if ($ip === '') return false;

        $dir = app_path('storage/rate-limits');
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) return false;
        @chmod($dir, 0700);

        $key = hash('sha256', $scope . '|' . $ip);
        $path = $dir . '/' . $key . '.json';
        $handle = @fopen($path, 'c+');
        if ($handle === false) return false;

        try {
            if (!flock($handle, LOCK_EX)) return false;
            rewind($handle);
            $raw = stream_get_contents($handle);
            $data = json_decode(is_string($raw) ? $raw : '', true);
            $now = time();
            $attempts = is_array($data) && isset($data['attempts']) && is_array($data['attempts'])
                ? array_values(array_filter($data['attempts'], static fn($t): bool => is_int($t) && $t > ($now - $windowSeconds)))
                : [];

            if (count($attempts) >= $maximum) {
                $allowed = false;
            } else {
                $attempts[] = $now;
                $allowed = true;
            }

            rewind($handle);
            if (!ftruncate($handle, 0)) return false;
            $written = fwrite($handle, json_encode(['attempts' => $attempts], JSON_THROW_ON_ERROR));
            fflush($handle);
            @chmod($path, 0600);
            return $written !== false && $allowed;
        } catch (Throwable $e) {
            Logger::log('security', 'warning', 'Affiliate authentication rate limiter failed: ' . $e->getMessage());
            return false;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private static function affiliateRegister(array $cfg): void
    {
        self::affiliateSession();
        $pdo = self::db($cfg);
        $error = '';
        $success = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!self::affiliatePostValid()) {
                $error = 'Session expired. Please submit the form again.';
            } elseif (!self::allowAffiliateAttempt('register', 5, 900)) {
                $error = 'Too many registration attempts. Please wait 15 minutes and try again.';
            } else {
                $name = trim((string)($_POST['full_name'] ?? ''));
                $email = strtolower(trim((string)($_POST['email'] ?? '')));
                $phone = trim((string)($_POST['phone'] ?? ''));
                $password = (string)($_POST['password'] ?? '');
                if (strlen($name) < 2 || strlen($name) > 500) $error = 'Enter your full name.';
                elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) $error = 'Enter a valid email address.';
                elseif ($phone !== '' && strlen($phone) > 30) $error = 'Phone number is too long.';
                elseif (strlen($password) < 10 || strlen($password) > 200) $error = 'Password must be at least 10 characters.';
                else {
                    $check = $pdo->prepare('SELECT id FROM `'.self::$prefix.'affiliates` WHERE email=? LIMIT 1');
                    $check->execute([$email]);
                    if ($check->fetchColumn()) $error = 'An account with this email already exists.';
                    else {
                        $code = '';
                        for ($i=0; $i<5; $i++) {
                            $candidate = strtoupper(bin2hex(random_bytes(5)));
                            $q = $pdo->prepare('SELECT id FROM `'.self::$prefix.'affiliates` WHERE referral_code=?');
                            $q->execute([$candidate]);
                            if (!$q->fetchColumn()) { $code = $candidate; break; }
                        }
                        if ($code === '') throw new RuntimeException('Could not generate a unique referral code.');
                        $publicRef = 'AF'.strtoupper(bin2hex(random_bytes(5)));
                        $parentCode = strtoupper(trim((string)($_GET['ref'] ?? '')));
                        $parentId = null;
                        if ($parentCode !== '' && preg_match('/^[A-Z0-9]{6,32}$/', $parentCode)) {
                            $parentQuery = $pdo->prepare('SELECT id FROM `'.self::$prefix.'affiliates` WHERE referral_code=? AND status="active" LIMIT 1');
                            $parentQuery->execute([$parentCode]);
                            $parentValue = $parentQuery->fetchColumn();
                            if ($parentValue !== false) $parentId = (int)$parentValue;
                        }
                        $insert = $pdo->prepare('INSERT INTO `'.self::$prefix.'affiliates` (public_ref,full_name,email,password_hash,phone,referral_code,parent_affiliate_id,status) VALUES (?,?,?,?,?,?,?, "pending")');
                        try {
                            $insert->execute([$publicRef,$name,$email,password_hash($password,PASSWORD_DEFAULT),$phone !== '' ? $phone : null,$code,$parentId]);
                            $success = 'Your application has been submitted. An administrator must approve your account before you can sign in.';
                        } catch (PDOException $e) {
                            if ((string)$e->getCode() === '23000') $error = 'This email or referral identity is already registered.';
                            else throw $e;
                        }
                    }
                }
            }
        }
        $body = '<section class="login-shell"><div class="login-intro"><span class="eyebrow">PARTNER PROGRAM</span><h2>Become a partner.</h2><p>Create your affiliate account and start sharing your referral link after approval.</p><p><a class="text-link" href="/affiliate/login">Already registered? Sign in →</a></p></div><form method="post" class="card login-card">'.self::affiliateCsrf();
        if ($error !== '') $body .= '<div class="alert err">'.h($error).'</div>';
        if ($success !== '') $body .= '<div class="alert">'.h($success).'</div>';
        $body .= '<label>Full name<input name="full_name" maxlength="120" autocomplete="name" required></label><label>Email address<input type="email" name="email" maxlength="190" autocomplete="email" required></label><label>Phone (optional)<input name="phone" maxlength="30" autocomplete="tel"></label><label>Password<input type="password" name="password" minlength="10" autocomplete="new-password" required></label><button class="btn btn-wide">Submit application</button><p class="muted">Accounts require administrator approval. Keep your password private.</p></form></section>';
        self::page('Affiliate registration',$body);
    }

    private static function affiliateLogin(array $cfg): void
    {
        self::affiliateSession();
        $pdo = self::db($cfg);
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!self::affiliatePostValid()) $error = 'Session expired. Please try again.';
            elseif (!self::allowAffiliateAttempt('login', 10, 900)) $error = 'Too many sign-in attempts. Please wait 15 minutes and try again.';
            else {
                $email = strtolower(trim((string)($_POST['email'] ?? '')));
                $password = (string)($_POST['password'] ?? '');
                $stmt = $pdo->prepare('SELECT id,password_hash,status FROM `'.self::$prefix.'affiliates` WHERE email=? LIMIT 1');
                $stmt->execute([$email]);
                $a = $stmt->fetch();
                if ($a && password_verify($password,(string)$a['password_hash'])) {
                    if ($a['status'] !== 'active') {
                        $error = $a['status'] === 'pending' ? 'Your application is awaiting administrator approval.' : 'This affiliate account is not active. Contact support.';
                    } else {
                        session_regenerate_id(true);
                        $_SESSION['affiliate_id'] = (int)$a['id'];
                        $_SESSION['affiliate_csrf'] = bin2hex(random_bytes(32));
                        header('Location: /affiliate/dashboard');
                        return;
                    }
                } else $error = 'Invalid email or password.';
            }
        }
        $body = '<section class="login-shell"><div class="login-intro"><span class="eyebrow">AFFILIATE AREA</span><h2>Your partner account.</h2><p>Check referrals and commission history from your dashboard.</p><p><a class="text-link" href="/affiliate/register">Create an affiliate account →</a></p></div><form method="post" class="card login-card">'.self::affiliateCsrf();
        if ($error !== '') $body .= '<div class="alert err">'.h($error).'</div>';
        $body .= '<label>Email address<input type="email" name="email" autocomplete="username" required></label><label>Password<input type="password" name="password" autocomplete="current-password" required></label><button class="btn btn-wide">Sign in</button></form></section>';
        self::page('Affiliate sign in',$body);
    }

    private static function affiliateLogout(): void
    {
        self::affiliateSession();
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && self::affiliatePostValid()) {
            unset($_SESSION['affiliate_id']);
            session_regenerate_id(true);
            $_SESSION['affiliate_csrf'] = bin2hex(random_bytes(32));
        }
        header('Location: /affiliate/login');
    }

    private static function affiliateDashboard(array $cfg, array $a): void
    {
        $pdo=self::db($cfg); $p=self::$prefix; self::affiliateSession();
        $notice=''; $error='';
        if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='withdrawal_request') {
            if(!self::affiliatePostValid()) $error='Session expired. Please reload and try again.';
            else {
                try {
                    $method=(string)($_POST['method']??'');
                    $account=trim((string)($_POST['account_number']??''));
                    $amount=filter_var($_POST['amount']??null,FILTER_VALIDATE_FLOAT);
                    if($amount===false || $amount<=0) throw new InvalidArgumentException('Enter a valid withdrawal amount.');
                    $id=(new AffiliateAccounting($pdo,$p))->requestWithdrawal((int)$a['id'],$method,$account,(float)$amount);
                    $notice='Withdrawal request #'.$id.' submitted for administrator review.';
                } catch(Throwable $e) { $error=$e->getMessage(); }
            }
        }
        $count=static function(string $sql,array $params=[])use($pdo):string{$st=$pdo->prepare($sql);$st->execute($params);return(string)$st->fetchColumn();};
        $visits=$count('SELECT COUNT(*) FROM `'.$p.'referral_visits` WHERE affiliate_id=?',[$a['id']]);
        $clients=$count('SELECT COUNT(*) FROM `'.$p.'referred_clients` WHERE affiliate_id=?',[$a['id']]);
        $commissionCount=$count('SELECT COUNT(*) FROM `'.$p.'commissions` WHERE affiliate_id=?',[$a['id']]);
        $pending=$count('SELECT COUNT(*) FROM `'.$p.'commissions` WHERE affiliate_id=? AND status="on_hold"',[$a['id']]);
        $balance=(new AffiliateAccounting($pdo,$p))->balance((int)$a['id']);
        $whmcsBase=Db::getSetting($pdo,$p,'whmcs_url')??''; $base=$whmcsBase!==''?rtrim($whmcsBase,'/'):app_base_url();
        $refUrl=$base.'/?ref='.rawurlencode((string)$a['referral_code']);
        $body='';
        if($notice!=='')$body.='<div class="alert">'.h($notice).'</div>';
        if($error!=='')$body.='<div class="alert err">'.h($error).'</div>';
        $body.='<section class="welcome"><div><span class="eyebrow">AFFILIATE DASHBOARD</span><h2>Welcome, '.h($a['full_name']).'</h2><p>Your account is active. Share your referral link to reach new customers.</p></div><span class="status good">Active partner</span></section><section class="stat-grid"><article class="stat-card"><span>Referral visits</span><strong>'.h($visits).'</strong><small>Recorded visits</small></article><article class="stat-card"><span>Referred clients</span><strong>'.h($clients).'</strong><small>Attributed clients</small></article><article class="stat-card"><span>Commission entries</span><strong>'.h($commissionCount).'</strong><small>Recorded commissions</small></article><article class="stat-card"><span>Available balance</span><strong>'.h(number_format($balance,2)).' BDT</strong><small>Eligible commission credits</small></article></section><section class="card form-card"><span class="eyebrow">YOUR REFERRAL LINK</span><h3>Share your unique link</h3><p class="muted">Referral visits and attribution are recorded when the WHMCS referral hook is installed and configured.</p><div class="referral-link"><code>'.h($refUrl).'</code></div><p class="muted">Referral code: <strong>'.h($a['referral_code']).'</strong></p></section>';
        $services=$pdo->prepare('SELECT service_name,domain_name,service_type,next_due_date,last_renewal_date,renewal_count,display_status FROM `'.$p.'client_services` WHERE affiliate_id=? ORDER BY next_due_date ASC LIMIT 50');
        $services->execute([$a['id']]);
        $body.='<section class="card table-card"><div class="table-intro"><div><span class="eyebrow">CLIENT SERVICES</span><h3>Referred service tracking</h3></div></div><div class="table-scroll"><table><thead><tr><th>Service</th><th>Type</th><th>Next due</th><th>Last renewal</th><th>Renewals</th><th>Status</th></tr></thead><tbody>';
        $serviceRows=$services->fetchAll();
        foreach($serviceRows as $r)$body.='<tr><td><strong>'.h($r['service_name']).'</strong><small class="subline">'.h($r['domain_name']??'').'</small></td><td>'.h($r['service_type']).'</td><td>'.h($r['next_due_date']??'—').'</td><td>'.h($r['last_renewal_date']??'—').'</td><td>'.(int)$r['renewal_count'].'</td><td>'.h(ucwords(str_replace('_',' ',$r['display_status']))).'</td></tr>';
        if(!$serviceRows)$body.='<tr><td colspan="6" class="empty">No referred services have synced yet.</td></tr>';
        $body.='</tbody></table></div></section>';
        $stmt=$pdo->prepare('SELECT commission_type,base_amount,amount,currency,status,created_at FROM `'.$p.'commissions` WHERE affiliate_id=? ORDER BY id DESC LIMIT 10');
        $stmt->execute([$a['id']]); $body.='<section class="card table-card"><div class="table-intro"><div><span class="eyebrow">EARNINGS</span><h3>Recent commissions</h3></div></div><div class="table-scroll"><table><thead><tr><th>Type</th><th>Order value</th><th>Commission</th><th>Status</th><th>Date</th></tr></thead><tbody>';
        $commissionRows=$stmt->fetchAll();
        foreach($commissionRows as $r)$body.='<tr><td>'.h(ucwords(str_replace('_',' ',$r['commission_type']))).'</td><td>'.h(number_format((float)$r['base_amount'],2).' '.$r['currency']).'</td><td><strong>'.h(number_format((float)$r['amount'],2).' '.$r['currency']).'</strong></td><td>'.h(ucwords(str_replace('_',' ',$r['status']))).'</td><td>'.h(date('d M Y',strtotime($r['created_at']))).'</td></tr>';
        if(!$commissionRows)$body.='<tr><td colspan="5" class="empty">No commission records yet.</td></tr>';
        $body.='</tbody></table></div></section>';
        $withdrawals=$pdo->prepare('SELECT id,method,amount,currency,status,transaction_id,requested_at FROM `'.$p.'withdrawals` WHERE affiliate_id=? ORDER BY id DESC LIMIT 20');
        $withdrawals->execute([$a['id']]);
        $body.='<section class="card form-card"><span class="eyebrow">PAYOUTS</span><h3>Request a withdrawal</h3><p class="muted">Bangladesh bKash/Nagad manual payout. Minimum amount and available balance rules are enforced by the server.</p><form method="post">'.self::affiliateCsrf().'<input type="hidden" name="action" value="withdrawal_request"><div class="form-grid"><label>Payment method<select name="method" required><option value="bkash">bKash</option><option value="nagad">Nagad</option></select></label><label>Wallet mobile number<input name="account_number" inputmode="numeric" pattern="01[3-9][0-9]{8}" placeholder="01XXXXXXXXX" required></label><label>Amount (BDT)<input type="number" min="500" step="0.01" name="amount" required></label></div><button class="btn">Submit withdrawal request</button></form><div class="table-scroll"><table><thead><tr><th>Request</th><th>Method</th><th>Amount</th><th>Status</th><th>Transaction ID</th></tr></thead><tbody>';
        $wdRows=$withdrawals->fetchAll();
        foreach($wdRows as $w)$body.='<tr><td>#'.(int)$w['id'].'</td><td>'.h(strtoupper($w['method'])).'</td><td>'.h(number_format((float)$w['amount'],2).' '.$w['currency']).'</td><td>'.h(ucfirst($w['status'])).'</td><td>'.h($w['transaction_id']??'—').'</td></tr>';
        if(!$wdRows)$body.='<tr><td colspan="5" class="empty">No withdrawal requests yet.</td></tr>';
        $body.='</tbody></table></div></section>';
        $nav='<header class="top"><a class="brand" href="/affiliate/dashboard"><span class="brand-mark">R</span><span>Affiliate<span class="brand-light">Portal</span></span></a><nav><a href="/affiliate/dashboard" aria-current="page">Dashboard</a></nav><form method="post" action="/affiliate/logout">'.self::affiliateCsrf().'<button class="logout">Sign out</button></form></header>';
        self::page('My affiliate account',$body,$nav);
    }

    private static function whmcs(array $cfg): void
    {
        $admin = self::admin($cfg);
        $pdo = self::db($cfg);
        $p = self::$prefix;
        $url = Db::getSetting($pdo, $p, 'whmcs_url') ?? '';
        $identifier = Db::getSetting($pdo, $p, 'whmcs_api_identifier') ?? '';
        $cookieDomain = Db::getSetting($pdo, $p, 'tracking_cookie_domain') ?? '';
        $message = '';
        $error = false;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!self::ok()) {
                $message = 'Your session expired. Please try again.';
                $error = true;
            } else {
                $url = WhmcsClient::normalizeUrl((string) ($_POST['url'] ?? '')) ?? '';
                $identifier = trim((string) ($_POST['identifier'] ?? ''));
                $secret = (string) ($_POST['secret'] ?? '');
                $cookieDomain = strtolower(trim((string) ($_POST['tracking_cookie_domain'] ?? '')));
                if ($cookieDomain !== '' && !preg_match('/^\.[a-z0-9-]+(?:\.[a-z0-9-]+)+$/', $cookieDomain)) {
                    $message = 'Cookie domain must be blank or a parent domain such as .example.com.';
                    $error = true;
                } elseif ($url !== '' && $identifier !== '' && $secret !== '') {
                    $client = new WhmcsClient($url, $identifier, $secret);
                    $result = $client->verify();
                    if ($result['connected']) {
                        $pdo->beginTransaction();
                        try {
                            Db::upsertSetting($pdo, $p, 'whmcs_url', $url);
                            Db::upsertSetting($pdo, $p, 'tracking_cookie_domain', $cookieDomain);
                            Db::upsertSetting($pdo, $p, 'whmcs_api_identifier', $identifier);
                            Db::upsertSetting($pdo, $p, 'whmcs_api_secret', Crypto::encrypt($secret, $cfg['app']['key']), true);
                            Db::upsertSetting($pdo, $p, 'whmcs_status', 'connected');
                            $pdo->commit();
                            $message = 'Connection verified and settings saved.';
                        } catch (Throwable $e) {
                            if ($pdo->inTransaction()) $pdo->rollBack();
                            throw $e;
                        }
                    } else {
                        $message = (string) ($result['message'] ?? 'Could not verify the WHMCS connection.');
                        $error = true;
                    }
                } else {
                    $message = 'Please complete all fields. The secret is never displayed after saving.';
                    $error = true;
                }
            }
        }

        $body = '<section class="card form-card"><div class="card-heading"><div><span class="eyebrow">API CONFIGURATION</span><h3>Connect your WHMCS installation</h3></div></div><p class="muted">Use a dedicated API role with only the permissions required by the affiliate portal. Your API secret is encrypted before it is stored.</p>';
        if ($message !== '') $body .= '<div class="alert ' . ($error ? 'err' : '') . '">' . h($message) . '</div>';
        $body .= '<form method="post">' . self::csrf() . '<label>WHMCS system URL<input type="url" name="url" value="' . h($url) . '" placeholder="https://billing.example.com" required></label><label>Shared tracking cookie domain (optional)<input name="tracking_cookie_domain" value="' . h($cookieDomain) . '" placeholder=".example.com"><small>Leave blank for host-only cookies. Use a parent domain only when the portal and WHMCS are subdomains of the same domain.</small></label><label>API Identifier<input name="identifier" value="' . h($identifier) . '" autocomplete="off" required></label><label>API Secret<input type="password" name="secret" autocomplete="new-password" placeholder="Enter secret to verify and save" required></label><button class="btn">Verify and save connection</button></form></section>';
        self::page('WHMCS integration', $body, self::nav($admin));
    }

    /**
     * Read-only stable release checker. No application or database files are changed.
     */
    private static function updates(array $cfg, array $admin): void
    {
        if (($admin['role'] ?? '') !== 'super_admin') {
            http_response_code(403);
            self::page('Access denied', '<section class="card"><p>Only a super administrator can access product update controls.</p></section>', self::nav($admin));
            return;
        }
        self::session();
        $owner = (string) ($cfg['updates']['owner'] ?? 'mahfuzreham');
        $repository = (string) ($cfg['updates']['repository'] ?? 'whmcs-affilated');
        $service = new UpdateManager($owner, $repository, app_path('storage'));
        $error = '';
        $refresh = false;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!self::ok()) {
                $error = 'Your session expired. Please reload and try again.';
            } elseif (($_POST['action'] ?? '') === 'check') {
                $refresh = true;
            }
        }
        $result = null;
        if ($error === '') {
            try {
                $result = $service->latestStable($refresh);
            } catch (Throwable $e) {
                $error = $e->getMessage();
                Logger::log('updates', 'warning', $error);
            }
        }
        $latest = is_array($result['release'] ?? null) ? $result['release'] : null;
        $comparison = $latest ? UpdateManager::compare(APP_VERSION, (string) $latest['version']) : 0;
        $body = '<section class="card form-card"><div class="card-heading"><div><span class="eyebrow">RELEASE CHANNEL</span><h3>Stable releases</h3></div><span class="status neutral">Manual updates only</span></div>';
        $body .= '<p class="muted">Installed version <strong>' . h(APP_VERSION) . '</strong>. This page checks published GitHub Releases only. Checking is read-only; it never changes application files or the database.</p>';
        if ($error !== '') $body .= '<div class="alert err">' . h($error) . '</div>';
        if ($latest) {
            $body .= '<div class="update-summary"><p><span class="muted">Latest stable release</span><br><strong>' . h($latest['name']) . '</strong> <code>' . h($latest['version']) . '</code></p>';
            $body .= '<p class="muted">Published: ' . h($latest['published_at'] ?: 'Not provided') . '</p>';
            $body .= '<p><span class="status ' . ($comparison > 0 ? 'good' : 'neutral') . '">' . ($comparison > 0 ? 'Update available' : ($comparison === 0 ? 'Up to date' : 'Installed version is newer')) . '</span></p>';
            if (!empty($latest['html_url']) && str_starts_with($latest['html_url'], 'https://github.com/')) $body .= '<p><a class="text-link" href="' . h($latest['html_url']) . '" target="_blank" rel="noopener noreferrer">View release notes on GitHub</a></p>';
            if ($latest['body'] !== '') $body .= '<div class="release-notes"><h4>Release notes</h4><pre>' . h($latest['body']) . '</pre></div>';
            $body .= '</div>';
        } elseif ($error === '') {
            $body .= '<p class="muted">No published stable release was found.</p>';
        }
        if ($result) $body .= '<p class="muted">Last checked: ' . h($result['checked_at']) . ' (UTC)</p>';
        $body .= '<form method="post">' . self::csrf() . '<input type="hidden" name="action" value="check"><button class="btn">Check for updates</button></form>';
        $body .= '<div class="alert">The update installer, signed package verification, backup/restore and one-click update are not enabled yet. Do not upload or replace application files from this screen.</div></section>';
        self::page('Product updates', $body, self::nav($admin));
    }

}
