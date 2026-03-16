<?php
// transcribe_chunk.php
// Empfängt einen Audio-Chunk vom Browser und sendet ihn zur Transkription an Deepgram.
// Der Deepgram API-Key bleibt dabei immer server-seitig – kein Key im Browser.

session_start();
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    http_response_code(403);
    echo json_encode(['error' => 'Nicht authorisiert.']);
    exit;
}

require_once 'config.php';
header('Content-Type: application/json');

if (!isset($_FILES['audio'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Keine Audiodatei erhalten.']);
    exit;
}

// Modell aus POST-Parameter (nur erlaubte Werte)
$allowedModels = ['nova-3', 'nova-2', 'enhanced'];
$model = isset($_POST['model']) && in_array($_POST['model'], $allowedModels)
    ? $_POST['model']
    : DEFAULT_TRANSCRIPTION_MODEL;

$language = TRANSCRIPTION_LANGUAGE;

$audioFile = $_FILES['audio'];
if ($audioFile['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['error' => 'Upload-Fehler: ' . $audioFile['error']]);
    exit;
}

// Zu kleine Chunks überspringen (unter 1 KB = wahrscheinlich Stille)
if ($audioFile['size'] < 1024) {
    echo json_encode(['text' => '']);
    exit;
}

$audioData = file_get_contents($audioFile['tmp_name']);
if ($audioData === false) {
    http_response_code(500);
    echo json_encode(['error' => 'Audiodatei konnte nicht gelesen werden.']);
    exit;
}

// MIME-Typ bestimmen (iOS sendet audio/mp4, andere audio/webm)
$mimeType = $audioFile['type'];
if (empty($mimeType) || $mimeType === 'application/octet-stream') {
    // Fallback: anhand der Magic Bytes bestimmen
    $header = substr($audioData, 0, 12);
    if (strpos($header, 'ftyp') !== false || strpos($header, 'moov') !== false) {
        $mimeType = 'audio/mp4';
    } else {
        $mimeType = 'audio/webm';
    }
}

// Deepgram REST API aufrufen
$url = "https://api.deepgram.com/v1/listen"
     . "?model={$model}"
     . "&language={$language}"
     . "&smart_format=true"
     . "&punctuate=true"
     . "&filler_words=false";

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $audioData);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 30);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Authorization: Token ' . DEEPGRAM_API_KEY,
    'Content-Type: ' . $mimeType,
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);
curl_close($ch);

if ($curlError) {
    http_response_code(502);
    echo json_encode(['error' => 'Netzwerkfehler: ' . $curlError]);
    exit;
}

if ($httpCode !== 200) {
    http_response_code(502);
    echo json_encode([
        'error' => 'Deepgram Fehler (HTTP ' . $httpCode . ').',
        'details' => json_decode($response)
    ]);
    exit;
}

$data = json_decode($response, true);
$transcript = $data['results']['channels'][0]['alternatives'][0]['transcript'] ?? '';

echo json_encode(['text' => trim($transcript)]);
