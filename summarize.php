<?php
// summarize.php – Claude API Edition
session_start();
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    http_response_code(403);
    echo json_encode(['error' => 'Nicht authorisiert.']);
    exit;
}

require_once 'config.php';
header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);
$transcript = $input['text'] ?? '';
$prompt     = $input['prompt'] ?? SUMMARY_PROMPT;
$documentIds = $input['documents'] ?? [];

// Modell validieren
$allowedModels = ['claude-haiku-4-5-20251001', 'claude-sonnet-4-6', 'claude-opus-4-6'];
$model = isset($input['model']) && in_array($input['model'], $allowedModels)
    ? $input['model']
    : DEFAULT_AI_MODEL;

if (empty(trim($transcript))) {
    http_response_code(400);
    echo json_encode(['error' => 'Kein Text zur Zusammenfassung erhalten.']);
    exit;
}

// Nachrichteninhalt aufbauen (multimodal: Dokumente + Transkript)
$content = [];
$uploadDir = __DIR__ . '/uploads/';

foreach ($documentIds as $docId) {
    // Sicherheitsprüfung: Nur einfache Dateinamen erlaubt, keine Pfadtraversal
    $safeId = basename($docId);
    $docPath = $uploadDir . $safeId;
    if (!file_exists($docPath)) continue;

    $mimeType = mime_content_type($docPath);
    $fileData = base64_encode(file_get_contents($docPath));

    if (in_array($mimeType, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'])) {
        $content[] = [
            'type' => 'text',
            'text' => 'Folgendes Dokument wurde während der Vorlesung verteilt oder fotografiert:'
        ];
        $content[] = [
            'type' => 'image',
            'source' => [
                'type'       => 'base64',
                'media_type' => $mimeType,
                'data'       => $fileData,
            ]
        ];
    } elseif ($mimeType === 'application/pdf') {
        $content[] = [
            'type' => 'document',
            'source' => [
                'type'       => 'base64',
                'media_type' => 'application/pdf',
                'data'       => $fileData,
            ]
        ];
    }
}

// Transkript hinzufügen
$content[] = [
    'type' => 'text',
    'text' => "Vorlesungstranskript:\n\n" . $transcript
];

$payload = [
    'model'      => $model,
    'max_tokens' => 4096,
    'system'     => $prompt,
    'messages'   => [
        ['role' => 'user', 'content' => $content]
    ]
];

$ch = curl_init('https://api.anthropic.com/v1/messages');
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 120);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'x-api-key: ' . ANTHROPIC_API_KEY,
    'anthropic-version: 2023-06-01',
    'anthropic-beta: pdfs-2024-09-25',
    'Content-Type: application/json',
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
        'error'   => 'Claude API Fehler (HTTP ' . $httpCode . ').',
        'details' => json_decode($response)
    ]);
    exit;
}

$data = json_decode($response, true);
$summaryText = $data['content'][0]['text'] ?? 'Keine Zusammenfassung erhalten.';

echo json_encode(['text' => $summaryText]);
