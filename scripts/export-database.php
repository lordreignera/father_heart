<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

require dirname(__DIR__).'/vendor/autoload.php';

$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (DB::connection()->getDriverName() !== 'mysql') {
    throw new RuntimeException('This export requires the configured MySQL connection.');
}

$database = DB::connection()->getDatabaseName();
if ($database !== config('admin.seed_database')) {
    throw new RuntimeException('The configured database is not the expected new Laravel database. Export stopped.');
}

$adminEmail = config('admin.email');
if (! $adminEmail || ! User::where('email', $adminEmail)->first()?->isSuperAdmin()) {
    throw new RuntimeException('The configured super administrator account is missing or does not have its role. Export stopped.');
}

$tables = array_map(fn (object $row): array => array_change_key_case((array) $row, CASE_LOWER), DB::select(
    "SELECT table_name, engine FROM information_schema.tables WHERE table_schema = ? AND table_type = 'BASE TABLE' ORDER BY table_name",
    [$database],
));
$nonTransactional = array_values(array_map(
    fn (array $table): string => $table['table_name'],
    array_filter($tables, fn (array $table): bool => $table['engine'] !== 'InnoDB'),
));
if ($nonTransactional) {
    throw new RuntimeException('Single-transaction export stopped: non-InnoDB tables are present: '.implode(', ', $nonTransactional));
}

$connection = config('database.connections.mysql');
$directory = storage_path('app/private/database-exports');
if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
    throw new RuntimeException('Could not create the private database export directory.');
}

$basename = $database.'-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4));
$path = $directory.DIRECTORY_SEPARATOR.$basename.'.sql';
$binary = getenv('MYSQLDUMP_BINARY') ?: 'mysqldump';
$arguments = [
    $binary,
    '--default-character-set=utf8mb4',
    '--single-transaction',
    '--quick',
    '--skip-lock-tables',
    '--no-tablespaces',
    '--set-gtid-purged=OFF',
    '--routines',
    '--events',
    '--triggers',
    '--hex-blob',
    '--skip-add-drop-table',
    '--host='.(string) $connection['host'],
    '--port='.(string) $connection['port'],
    '--user='.(string) $connection['username'],
    '--result-file='.$path,
    $database,
];

$process = new Process($arguments, base_path(), ['MYSQL_PWD' => (string) ($connection['password'] ?? '')]);
$process->setTimeout(null);
$process->run();
if (! $process->isSuccessful() || ! is_file($path) || filesize($path) === 0) {
    if (is_file($path)) unlink($path);
    throw new RuntimeException('Database export failed: '.trim($process->getErrorOutput()));
}
@chmod($path, 0600);

$compressedPath = $path.'.gz';
$source = fopen($path, 'rb');
$compressed = gzopen($compressedPath, 'wb9');
if (! $source || ! $compressed) {
    if ($source) fclose($source);
    if ($compressed) gzclose($compressed);
    throw new RuntimeException('SQL export succeeded, but the compressed copy could not be opened.');
}
$compressionError = null;
try {
    while (! feof($source)) {
        $chunk = fread($source, 1024 * 1024);
        if ($chunk === false || ($chunk !== '' && gzwrite($compressed, $chunk) !== strlen($chunk))) {
            throw new RuntimeException('Could not finish compressing the SQL export.');
        }
    }
} catch (Throwable $exception) {
    $compressionError = $exception;
} finally {
    fclose($source);
    gzclose($compressed);
}
if ($compressionError) {
    unlink($compressedPath);
    throw $compressionError;
}
@chmod($compressedPath, 0600);

$counts = [];
foreach (['users', 'people', 'assessments', 'distribution_events', 'legacy_source_records'] as $table) {
    $counts[$table] = (int) DB::table($table)->count();
}
$manifest = [
    'database' => $database,
    'created_at_utc' => gmdate('c'),
    'file' => basename($path),
    'bytes' => filesize($path),
    'sha256' => hash_file('sha256', $path),
    'compressed_file' => basename($compressedPath),
    'compressed_bytes' => filesize($compressedPath),
    'compressed_sha256' => hash_file('sha256', $compressedPath),
    'tables' => count($tables),
    'key_table_counts' => $counts,
    'import_target' => 'Empty MySQL database',
];
$manifestPath = $directory.DIRECTORY_SEPARATOR.$basename.'.manifest.json';
if (file_put_contents($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), LOCK_EX) === false) {
    throw new RuntimeException('SQL export succeeded but its manifest could not be written: '.$path);
}
@chmod($manifestPath, 0600);

echo json_encode(['sql' => $path, 'gzip' => $compressedPath, 'manifest' => $manifestPath] + $manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
