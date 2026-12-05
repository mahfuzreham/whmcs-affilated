<?php
declare(strict_types=1);
function install_h(string $s): string { return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
function install_page(string $title,string $body): void {
 echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.install_h($title).'</title><link rel="stylesheet" href="/assets/admin.css"></head><body><main class="wrap"><h1>'.install_h($title).'</h1>'.$body.'</main></body></html>';
}
function install_csrf(): string { if(session_status()!==PHP_SESSION_ACTIVE)session_start();$_SESSION['install_csrf']??=bin2hex(random_bytes(32));return '<input type="hidden" name="_csrf" value="'.install_h($_SESSION['install_csrf']).'">'; }
function install_csrf_ok(): bool { return isset($_POST['_csrf'],$_SESSION['install_csrf'])&&hash_equals($_SESSION['install_csrf'],(string)$_POST['_csrf']); }
