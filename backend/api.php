<?php
// Single-file API router for the PropVista website + admin dashboard.
// Public actions (no login needed): get_public, add_lead
// Admin-only actions: get_all, save, upload_brochure, change_password, logout
// "save" allows one unauthenticated write per key ONLY if that key has never been
// written yet — this lets the admin dashboard self-seed its starter data the very
// first time it loads after deployment, without needing a separate seed script.
// Every write after that requires a logged-in admin session.

session_start();
header('Content-Type: application/json; charset=utf-8');

require __DIR__ . '/db.php';

const SYNCED_KEYS = ['pv_props', 'pv_blogs', 'pv_coming_soon', 'pv_enqs', 'pv_devs', 'pv_locs', 'pv_site_stats'];

function is_admin() {
    return !empty($_SESSION['pv_admin']);
}
function require_admin() {
    if (!is_admin()) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Not authenticated']);
        exit;
    }
}
function read_json_body() {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

$action = $_GET['action'] ?? '';

switch ($action) {

    case 'get_public': {
        echo json_encode([
            'pv_props'       => kv_get('pv_props', []),
            'pv_blogs'       => kv_get('pv_blogs', []),
            'pv_coming_soon' => kv_get('pv_coming_soon', []),
            'pv_devs'        => kv_get('pv_devs', []),
            'pv_site_stats'  => kv_get('pv_site_stats', null),
        ]);
        break;
    }

    case 'whoami': {
        echo json_encode(['ok' => is_admin()]);
        break;
    }

    case 'get_all': {
        require_admin();
        echo json_encode([
            'pv_props'       => kv_get('pv_props', []),
            'pv_blogs'       => kv_get('pv_blogs', []),
            'pv_coming_soon' => kv_get('pv_coming_soon', []),
            'pv_enqs'        => kv_get('pv_enqs', []),
            'pv_devs'        => kv_get('pv_devs', []),
            'pv_locs'        => kv_get('pv_locs', []),
            'pv_site_stats'  => kv_get('pv_site_stats', null),
        ]);
        break;
    }

    case 'login': {
        $body = read_json_body();
        $user = trim($body['user'] ?? '');
        $pass = (string) ($body['pass'] ?? '');
        $row = pv_db()->query("SELECT username, password_hash FROM admin_creds WHERE id = 1")->fetch();
        if ($row && $user === $row['username'] && password_verify($pass, $row['password_hash'])) {
            $_SESSION['pv_admin'] = true;
            echo json_encode(['ok' => true]);
        } else {
            http_response_code(401);
            echo json_encode(['ok' => false]);
        }
        break;
    }

    case 'logout': {
        $_SESSION = [];
        echo json_encode(['ok' => true]);
        break;
    }

    case 'change_password': {
        require_admin();
        $body = read_json_body();
        $old = (string) ($body['oldPass'] ?? '');
        $new = (string) ($body['newPass'] ?? '');
        if (strlen($new) < 6) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'New password too short']);
            break;
        }
        $row = pv_db()->query("SELECT password_hash FROM admin_creds WHERE id = 1")->fetch();
        if (!$row || !password_verify($old, $row['password_hash'])) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Current password incorrect']);
            break;
        }
        $hash = password_hash($new, PASSWORD_DEFAULT);
        pv_db()->prepare("UPDATE admin_creds SET password_hash = ? WHERE id = 1")->execute([$hash]);
        echo json_encode(['ok' => true]);
        break;
    }

    case 'save': {
        $key = $_GET['key'] ?? '';
        if (!in_array($key, SYNCED_KEYS, true)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Unknown key']);
            break;
        }
        if (kv_exists($key)) require_admin();
        $value = read_json_body();
        kv_set($key, $value);
        echo json_encode(['ok' => true]);
        break;
    }

    case 'add_lead': {
        $body = read_json_body();
        $name = trim(mb_substr($body['name'] ?? '', 0, 120));
        $phone = trim(mb_substr($body['phone'] ?? '', 0, 20));
        if ($name === '' || $phone === '') {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'name and phone required']);
            break;
        }
        $leads = kv_get('pv_enqs', []);
        $nextId = 1;
        foreach ($leads as $l) {
            if (isset($l['id']) && $l['id'] >= $nextId) $nextId = $l['id'] + 1;
        }
        $lead = [
            'id'      => $nextId,
            'name'    => $name,
            'phone'   => $phone,
            'email'   => trim(mb_substr($body['email'] ?? '', 0, 120)),
            'project' => trim(mb_substr($body['project'] ?? '', 0, 200)),
            'budget'  => trim(mb_substr($body['budget'] ?? '', 0, 60)),
            'date'    => date('d M, Y'),
            'source'  => trim(mb_substr($body['source'] ?? 'Website', 0, 60)),
            'status'  => 'New',
            'msg'     => trim(mb_substr($body['msg'] ?? '', 0, 500)),
        ];
        array_unshift($leads, $lead);
        kv_set('pv_enqs', $leads);
        echo json_encode(['ok' => true, 'id' => $nextId]);
        break;
    }

    case 'upload_brochure': {
        require_admin();
        if (empty($_FILES['file'])) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'No file uploaded']);
            break;
        }
        $file = $_FILES['file'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Upload failed']);
            break;
        }
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
        if ($mime !== 'application/pdf') {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'File must be a PDF']);
            break;
        }
        if ($file['size'] > 20 * 1024 * 1024) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'File too large (max 20MB)']);
            break;
        }
        $projectId = preg_replace('/[^a-zA-Z0-9_-]/', '', $_POST['project_id'] ?? 'project');
        $dir = __DIR__ . '/uploads/brochures';
        if (!is_dir($dir)) mkdir($dir, 0775, true);
        $safeName = $projectId . '-' . time() . '.pdf';
        move_uploaded_file($file['tmp_name'], $dir . '/' . $safeName);
        echo json_encode([
            'ok'   => true,
            'url'  => 'uploads/brochures/' . $safeName,
            'name' => basename($file['name']),
        ]);
        break;
    }

    default:
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Unknown action']);
}
