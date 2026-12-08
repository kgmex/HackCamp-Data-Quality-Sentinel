<?php
declare(strict_types=1);

use App\Core\LoginThrottle;
use App\Core\Security;
use App\Services\CsvUploadException;
use App\Services\CsvUploadGuard;

require dirname(__DIR__) . '/bootstrap.php';

function checkSecurity(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}
function rejected(callable $action): void
{
    try { $action(); } catch (CsvUploadException) { return; }
    throw new RuntimeException('Expected CSV rejection.');
}

$_SESSION = [];
$token = Security::csrfToken();
checkSecurity(strlen($token) === 64 && Security::validCsrf($token), 'Valid CSRF token');
checkSecurity(!Security::validCsrf(null) && !Security::validCsrf([]) && !Security::validCsrf('wrong'), 'Reject invalid CSRF');
$_SESSION = [];
checkSecurity(!Security::validCsrf($token) && Security::csrfToken() !== $token, 'New session invalidates old token');
checkSecurity(!Security::expired(1000, 2799) && Security::expired(1000, 2800), '30 minute session timeout');
checkSecurity(Security::expired(null, 2800) && Security::expired(3000, 2800), 'Invalid session timestamps');
$_SERVER['HTTPS'] = 'off';
$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
checkSecurity(!Security::isHttps(), 'Do not trust unverified proxy headers');
$_SERVER['HTTPS'] = 'on';
checkSecurity(Security::isHttps(), 'HTTPS detection');

$file = tempnam(sys_get_temp_dir(), 'dqs-throttle-');
if ($file === false) throw new RuntimeException('Could not create fixture.');
try {
    for ($i = 0; $i < 5; $i++) {
        // New instance each time: persisted independently of the session.
        checkSecurity((new LoginThrottle($file))->reserve('Alice', '192.0.2.1', 1000 + $i) === 0, 'Allow first five attempts');
    }
    $throttle = new LoginThrottle($file);
    checkSecurity($throttle->reserve('alice', '192.0.2.1', 1005) === 895, 'Sixth attempt blocked');
    checkSecurity($throttle->reserve('alice', '192.0.2.2', 1005) === 0, 'Separate source address');
    checkSecurity($throttle->reserve('bob', '192.0.2.1', 1005) === 0, 'Separate username');
    checkSecurity($throttle->reserve('alice', '192.0.2.1', 1900) === 0, 'Cooldown expires');
    $throttle->success('alice', '192.0.2.1', 1900);
    for ($i = 0; $i < 5; $i++) checkSecurity($throttle->reserve('alice', '192.0.2.1', 1900) === 0, 'Successful login resets account counter');
    for ($i = 0; $i < 30; $i++) checkSecurity($throttle->reserve('user'.$i, '192.0.2.3', 2000) === 0, 'IP limit allows 30 attempts');
    checkSecurity($throttle->reserve('other', '192.0.2.3', 2000) === 900, 'IP-wide limit prevents username rotation');
    checkSecurity($throttle->reserve('other', '192.0.2.3', 2900) === 0, 'IP cooldown expires');
    file_put_contents($file, 'broken-json');
    $blocked = false;
    try { $throttle->reserve('alice', '192.0.2.1', 3000); } catch (Throwable) { $blocked = true; }
    checkSecurity($blocked, 'Corrupt state fails closed');
} finally { unlink($file); }

checkSecurity(CsvUploadGuard::isText("\xEF\xBB\xBFid,name\r\n1,\"Élodie\"\r\n"), 'UTF-8 BOM and non-ASCII data');
checkSecurity(CsvUploadGuard::isText("id,description\n1,\"line one\nline two\"\n"), 'Multiline quoted data');
checkSecurity(!CsvUploadGuard::isText("PK\x03\x04\x00") && !CsvUploadGuard::isText("\xFF\xFEid") && !CsvUploadGuard::isText(''), 'Reject binary, invalid UTF-8 and empty files');
checkSecurity(!CsvUploadGuard::isText(str_repeat('a', CsvUploadGuard::MAX_BYTES + 1)), 'Reject oversized file');
CsvUploadGuard::checkRowCount(50000);
rejected(fn () => CsvUploadGuard::checkRowCount(50001));
rejected(fn () => CsvUploadGuard::validate(['error'=>UPLOAD_ERR_OK,'name'=>'bad.exe','tmp_name'=>__FILE__]));
rejected(fn () => CsvUploadGuard::validate(['error'=>UPLOAD_ERR_OK,'name'=>'fake.csv','tmp_name'=>__FILE__]));
rejected(fn () => CsvUploadGuard::validate(['error'=>UPLOAD_ERR_INI_SIZE]));
foreach (array_slice($argv, 1) as $sample) {
    checkSecurity(CsvUploadGuard::isText(file_get_contents($sample)), 'Sample file rejected: ' . basename($sample));
}
echo "PASS: CSRF, session timeout, HTTPS detection, persistent rate limits, CSV content and limits.\n";
