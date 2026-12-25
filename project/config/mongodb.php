<?php
/**
 * Koneksi Database MongoDB menggunakan ekstensi PHP mongodb & library mongodb/mongodb
 */

require_once __DIR__ . '/app.php';

/**
 * Memastikan ekstensi PHP mongodb dan Composer autoload sudah tersedia
 */
function ensure_mongodb_ready(): void
{
    if (!extension_loaded('mongodb')) {
        throw new RuntimeException(
            'Ekstensi PHP "mongodb" belum terpasang atau belum aktif di php.ini XAMPP.'
        );
    }

    $autoloadPath = dirname(__DIR__) . '/vendor/autoload.php';
    if (!file_exists($autoloadPath)) {
        throw new RuntimeException(
            'Folder vendor/ belum ada. Jalankan "composer install" di folder proyek terlebih dahulu.'
        );
    }

    require_once $autoloadPath;
}

/**
 * Mengembalikan objek MongoDB\Client (singleton agar hemat koneksi)
 */
function get_mongo_client(): \MongoDB\Client
{
    static $client = null;

    if ($client !== null) {
        return $client;
    }

    try {
        ensure_mongodb_ready();

        $uri = env_get('MONGODB_URI', 'mongodb://127.0.0.1:27017');
        $client = new \MongoDB\Client($uri);

        return $client;
    } catch (\Throwable $e) {
        if (env_get('APP_ENV', 'local') === 'local') {
            die('Koneksi MongoDB gagal: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
        }
        die('Terjadi gangguan koneksi database. Silakan coba beberapa saat lagi.');
    }
}

/**
 * Mengembalikan objek database MongoDB (default: nalaa_db)
 */
function get_mongo_db(): \MongoDB\Database
{
    $dbName = env_get('MONGODB_DATABASE', 'nalaa_db');
    return get_mongo_client()->selectDatabase($dbName);
}

/**
 * Helper untuk mengakses collection MongoDB secara konsisten
 * Contoh penggunaan: $users = mongo_collection('users');
 */
function mongo_collection(string $collectionName): \MongoDB\Collection
{
    return get_mongo_db()->selectCollection($collectionName);
}

/**
 * Helper membuat atau mengonversi string ID menjadi BSON ObjectId
 * Mengembalikan null jika format string ID tidak valid (24 karakter hex)
 */
function mongo_object_id(?string $id = null): ?\MongoDB\BSON\ObjectId
{
    if ($id === null) {
        return new \MongoDB\BSON\ObjectId();
    }

    if (!preg_match('/^[a-f\d]{24}$/i', $id)) {
        return null;
    }

    return new \MongoDB\BSON\ObjectId($id);
}

/**
 * Helper membuat timestamp waktu saat ini dalam format BSON UTCDateTime
 */
function mongo_now(): \MongoDB\BSON\UTCDateTime
{
    return new \MongoDB\BSON\UTCDateTime();
}
