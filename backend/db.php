<?php
// SQLite-backed key-value store. Each "key" (pv_props, pv_blogs, pv_coming_soon,
// pv_enqs) holds the entire JSON array, mirroring how the frontend already used
// localStorage — this keeps the PHP layer thin and avoids redesigning a relational
// schema for data shapes that already exist and work in the JS.

function pv_db() {
    static $db = null;
    if ($db !== null) return $db;
    $dir = __DIR__ . '/data';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    $db = new PDO('sqlite:' . $dir . '/propvista.sqlite');
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->exec("CREATE TABLE IF NOT EXISTS kv_store (
        key TEXT PRIMARY KEY,
        value TEXT NOT NULL,
        updated_at TEXT NOT NULL
    )");
    $db->exec("CREATE TABLE IF NOT EXISTS admin_creds (
        id INTEGER PRIMARY KEY CHECK (id = 1),
        username TEXT NOT NULL,
        password_hash TEXT NOT NULL
    )");
    $count = (int) $db->query("SELECT COUNT(*) FROM admin_creds")->fetchColumn();
    if ($count === 0) {
        $hash = password_hash('propvista2024', PASSWORD_DEFAULT);
        $db->prepare("INSERT INTO admin_creds (id, username, password_hash) VALUES (1, 'admin', ?)")->execute([$hash]);
    }
    return $db;
}

function kv_get($key, $default = null) {
    $stmt = pv_db()->prepare("SELECT value FROM kv_store WHERE key = ?");
    $stmt->execute([$key]);
    $row = $stmt->fetch();
    if (!$row) return $default;
    $decoded = json_decode($row['value'], true);
    return $decoded === null ? $default : $decoded;
}

function kv_exists($key) {
    $stmt = pv_db()->prepare("SELECT 1 FROM kv_store WHERE key = ?");
    $stmt->execute([$key]);
    return (bool) $stmt->fetchColumn();
}

function kv_set($key, $value) {
    $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $stmt = pv_db()->prepare("INSERT INTO kv_store (key, value, updated_at) VALUES (?, ?, datetime('now'))
        ON CONFLICT(key) DO UPDATE SET value = excluded.value, updated_at = excluded.updated_at");
    $stmt->execute([$key, $json]);
}
