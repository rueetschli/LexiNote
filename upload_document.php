<?php
// upload_document.php
// Verarbeitet den Upload von Dokumenten (Bilder, PDFs) die während einer Vorlesung
// verteilt wurden oder fotografiert wurden. Diese fliessen später in die Zusammenfassung ein.

session_start();
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    http_response_code(403);
    echo json_encode(['error' => 'Nicht authorisiert.']);
    exit;
}

header('Content-Type: application/json');

$uploadDir = __DIR__ . '/uploads/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0775, true);
}

if (!isset($_FILES['document'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Keine Datei erhalten.']);
    exit;
}

$file = $_FILES['document'];
if ($file['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['error' => 'Upload-Fehler (Code: ' . $file['error'] . ').']);
    exit;
}

// Maximale Dateigrösse: 20 MB
if ($file['size'] > 20 * 1024 * 1024) {
    http_response_code(400);
    echo json_encode(['error' => 'Datei zu gross. Maximum: 20 MB.']);
    exit;
}

// MIME-Typ anhand des tatsächlichen Dateiinhalts prüfen (sicherer als ['type'])
$mimeType = mime_content_type($file['tmp_name']);
$allowedTypes = [
    'image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp',
    'application/pdf'
];

if (!in_array($mimeType, $allowedTypes)) {
    http_response_code(400);
    echo json_encode(['error' => 'Dateityp nicht erlaubt. Erlaubt: Bilder (JPEG, PNG, GIF, WebP) und PDF.']);
    exit;
}

// Eindeutigen, sicheren Dateinamen generieren
date_default_timezone_set('Europe/Zurich');
$ext = match($mimeType) {
    'image/jpeg', 'image/jpg' => 'jpg',
    'image/png'               => 'png',
    'image/gif'               => 'gif',
    'image/webp'              => 'webp',
    'application/pdf'         => 'pdf',
    default                   => 'bin',
};

$uniqueId = 'doc_' . date('Y-m-d_H-i-s') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
$targetPath = $uploadDir . $uniqueId;

if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
    http_response_code(500);
    echo json_encode(['error' => 'Fehler beim Speichern der Datei.']);
    exit;
}

echo json_encode([
    'id'       => $uniqueId,
    'name'     => htmlspecialchars($file['name']),
    'type'     => $mimeType,
    'size'     => $file['size'],
]);
