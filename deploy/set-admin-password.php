<?php
// ------------------------------------------------------------------
//  Rubys Admin: set (or reset) an admin sign-in password from the server terminal.
//
//  Works for every Rubys admin (Whispering Willows, TeakTown, Serenity): it reads each
//  admin's own api/config.php and changes only that admin's database. Give several api
//  folders to set the same password in all of them; you type it once, at a hidden prompt.
//  It is never stored in plain text. Each database's users table is backed up first.
//
//  Run in WHM Terminal (root) or the account's cPanel Terminal:
//      php set-admin-password.php                          # uses ~/public_html/api
//      php set-admin-password.php /path/to/api [/path/to/api ...]
//  Delete this file afterwards.
// ------------------------------------------------------------------
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

function say(string $s = ''): void { fwrite(STDOUT, $s . "\n"); }
function stop(string $s): void { fwrite(STDERR, "\n$s\n"); exit(1); }
function ask(string $prompt): string {
  fwrite(STDOUT, $prompt);
  $line = fgets(STDIN);
  if ($line === false) stop('No input. Nothing was changed.');
  return trim($line);
}
// Reads a password showing one * per character, so you can see it arrived (and pasting worked).
function ask_hidden(string $prompt): string {
  fwrite(STDOUT, $prompt);
  $tty = DIRECTORY_SEPARATOR === '/' && function_exists('shell_exec') && posix_tty();
  if (!$tty) {
    $line = fgets(STDIN);
    if ($line === false) stop('No input. Nothing was changed.');
    return rtrim($line, "\r\n");
  }
  $old = trim((string)@shell_exec('stty -g 2>/dev/null'));
  $restore = function () use ($old) { @shell_exec($old !== '' ? 'stty ' . escapeshellarg($old) . ' 2>/dev/null' : 'stty sane 2>/dev/null'); };
  if (function_exists('pcntl_async_signals')) {
    pcntl_async_signals(true);
    pcntl_signal(SIGINT, function () use ($restore) { $restore(); fwrite(STDERR, "\nStopped. Nothing was changed.\n"); exit(1); });
  }
  @shell_exec('stty -icanon -echo min 1 time 0 2>/dev/null');
  $s = '';
  while (true) {
    $c = fgetc(STDIN);
    if ($c === false || $c === "\n" || $c === "\r") break;
    if ($c === "\x7f" || $c === "\x08") {              // backspace
      if ($s !== '') { $s = (string)preg_replace('/.$/su', '', $s); fwrite(STDOUT, "\x08 \x08"); }
      continue;
    }
    if (ord($c) < 32) continue;                          // ignore other control keys (e.g. Ctrl+V)
    $s .= $c;
    if ((ord($c) & 0xC0) !== 0x80) fwrite(STDOUT, '*'); // one * per character, not per byte
  }
  $restore();
  fwrite(STDOUT, "\n");
  return $s;
}
function posix_tty(): bool {
  return function_exists('posix_isatty') ? @posix_isatty(STDIN) : stream_isatty(STDIN);
}

// ---- one database: connect with that admin's own config.php ----
function open_db(string $apiDir): PDO {
  $config = $apiDir . '/config.php';
  if (!is_file($config)) stop("Can't find $config. Nothing was changed.");
  require $config;
  foreach (['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS'] as $c) {
    if (!defined($c)) stop("$config doesn't define $c. Nothing was changed.");
  }
  $port = defined('DB_PORT') ? ';port=' . (int)constant('DB_PORT') : '';
  $charset = defined('DB_CHARSET') ? constant('DB_CHARSET') : 'utf8mb4';
  try {
    return new PDO('mysql:host=' . DB_HOST . $port . ';dbname=' . DB_NAME . ';charset=' . $charset, DB_USER, DB_PASS, [
      PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
      PDO::ATTR_EMULATE_PREPARES => false,
    ]);
  } catch (Throwable $e) {
    stop("Could not connect to the database in $config: " . $e->getMessage());
  }
}

// Each database is handled in its own PHP process (every config.php defines the same constants).
// The child gets the email and the password HASH in its environment, never the password itself.
if (($argv[1] ?? '') === '--list' || ($argv[1] ?? '') === '--apply') {
  $apiDir = rtrim((string)($argv[2] ?? ''), '/\\');
  $pdo = open_db($apiDir);
  $users = $pdo->query('SELECT id, name, email, role, active FROM users ORDER BY role, email')->fetchAll();
  if ($argv[1] === '--list') {
    say('  ' . $apiDir . '  (database ' . DB_NAME . ')');
    foreach ($users as $u) {
      say(sprintf('      %-38s %-16s %s%s', $u['email'], $u['role'], $u['name'], $u['active'] ? '' : '  (inactive)'));
    }
    exit(0);
  }
  $email = (string)getenv('RUBYS_EMAIL');
  $hash = (string)getenv('RUBYS_HASH');
  $create = getenv('RUBYS_CREATE') === '1';
  if ($email === '' || $hash === '') stop('Missing email or hash. Nothing was changed.');
  $user = null;
  foreach ($users as $u) if (strtolower($u['email']) === $email) $user = $u;
  if ($user === null && !$create) { say("  " . DB_NAME . ": no account $email here, skipped."); exit(3); }

  // Back up the users table (hashes included), readable by the one running this only.
  $home = getenv('HOME') ?: dirname($apiDir, 2);
  $dir = $home . '/rubys-backups-' . date('Ymd');
  if (!is_dir($dir) && !@mkdir($dir, 0700, true)) stop("Could not create $dir. Nothing was changed in " . DB_NAME . '.');
  $file = $dir . '/users-' . DB_NAME . '-' . date('His') . '.json';
  $all = $pdo->query('SELECT * FROM users')->fetchAll();
  if (@file_put_contents($file, json_encode($all, JSON_PRETTY_PRINT)) === false) stop("Could not write $file. Nothing was changed in " . DB_NAME . '.');
  @chmod($file, 0600);

  $pdo->beginTransaction();
  if ($user === null) {
    $id = 'u' . bin2hex(random_bytes(6));
    $pdo->prepare('INSERT INTO users (id, name, email, password_hash, role, active, last_login) VALUES (?,?,?,?,?,1,NULL)')
        ->execute([$id, (string)(getenv('RUBYS_NAME') ?: 'Administrator'), $email, $hash, 'Administrator']);
    $what = "created $email as an Administrator";
  } else {
    $pdo->prepare('UPDATE users SET password_hash = ?, active = 1 WHERE id = ?')->execute([$hash, $user['id']]);
    $pdo->prepare('DELETE FROM sessions WHERE user_id = ?')->execute([$user['id']]);
    $what = "password set for $email" . ($user['active'] ? '' : ' (account active again)') . ', old sign-ins signed out';
  }
  $pdo->commit();
  say('  ' . DB_NAME . ": $what. Backup: $file");
  exit(0);
}

// ---- main: ask once, then set it in every api folder given ----
$dirs = array_map(fn($d) => rtrim((string)realpath($d) ?: $d, '/\\'), array_slice($argv, 1));
if (!$dirs) $dirs = [__DIR__ . '/public_html/api'];
foreach ($dirs as $d) if (!is_file($d . '/config.php')) stop("Can't find $d/config.php. Nothing was changed.");
$ini = php_ini_loaded_file();   // the child uses the same php.ini (and so the same MySQL driver)
$self = escapeshellarg(PHP_BINARY) . ($ini ? ' -c ' . escapeshellarg($ini) : '') . ' ' . escapeshellarg(__FILE__);
$run = function (string $mode, string $d) use ($self): int {
  passthru($self . ' ' . $mode . ' ' . escapeshellarg($d), $code);
  return $code;   // 0 done, 3 skipped (no such account), anything else failed
};

say('Sign-in accounts:');
foreach ($dirs as $d) if ($run('--list', $d) !== 0) stop('Nothing was changed.');
say();

$email = strtolower(ask('Admin ID (email) to set the password for: '));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) stop('That is not an email address. Nothing was changed.');
$create = '0';
$ok = strtolower(ask("If $email is missing in any of these, create it there as a new Administrator? (yes/no): "));
if ($ok === 'yes') {
  $create = '1';
  $name = ask('Name to show for a new account: ');
  putenv('RUBYS_NAME=' . ($name === '' ? 'Administrator' : $name));
}

$pw = ask_hidden('New password (at least 8 characters; each shows as *): ');
$len = function_exists('mb_strlen') ? mb_strlen($pw, 'UTF-8') : strlen($pw);
if ($len < 8) stop("Too short: got $len character" . ($len === 1 ? '' : 's') . ', need at least 8. Nothing was changed.'
  . "\nTip: in the WHM terminal Ctrl+V does not paste; type it, or right-click > Paste.");
if (ask_hidden('Type it again: ') !== $pw) stop("The two didn't match. Nothing was changed.");
$hash = password_hash($pw, PASSWORD_DEFAULT);
$pw = '';

putenv('RUBYS_EMAIL=' . $email);
putenv('RUBYS_HASH=' . $hash);
putenv('RUBYS_CREATE=' . $create);
$done = 0;
foreach ($dirs as $d) if ($run('--apply', $d) === 0) $done++;
putenv('RUBYS_HASH');
say($done === count($dirs) ? 'Done: the same password now opens every admin listed.'
  : "Changed in $done of " . count($dirs) . ' (see above).');
say('Delete this file now: rm ' . __FILE__);
