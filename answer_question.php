<?php
// answer_question.php – Claude API Edition
session_start();
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    http_response_code(403);
    echo json_encode(['error' => 'Nicht authorisiert.']);
    exit;
}

require_once 'config.php';
header('Content-Type: application/json');

$input    = json_decode(file_get_contents('php://input'), true);
$question = $input['question'] ?? '';

// Optionaler Kontext: die letzten Transkript-Segmente
$context  = $input['context'] ?? '';

// Modell validieren – für Live-Q&A standardmässig Haiku (schnell + günstig)
$allowedModels = ['claude-haiku-4-5-20251001', 'claude-sonnet-4-6', 'claude-opus-4-6'];
$model = isset($input['model']) && in_array($input['model'], $allowedModels)
    ? $input['model']
    : 'claude-haiku-4-5-20251001';

if (empty(trim($question))) {
    http_response_code(400);
    echo json_encode(['error' => 'Keine Frage erhalten.']);
    exit;
}

// Benutzernachricht: Bei vorhandenem Kontext diesen einbeziehen
$userMessage = $question;
if (!empty($context)) {
    $userMessage = "Kontext aus der aktuellen Vorlesung:\n{$context}\n\nFrage: {$question}";
}

$payload = [
    'model'      => $model,
    'max_tokens' => 300,
    'system'     => 'Du bist ein allwissender Experte und Studienassistent. Beantworte die folgende Frage kurz, präzise und korrekt auf Deutsch. Wenn ein Vorlesungskontext angegeben ist, beziehe diesen in deine Antwort ein.',
    'messages'   => [
        ['role' => 'user', 'content' => $userMessage]
    ]
];

$ch = curl_init('https://api.anthropic.com/v1/messages');
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 30);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'x-api-key: ' . ANTHROPIC_API_KEY,
    'anthropic-version: 2023-06-01',
    'Content-Type: application/json',
]);

$response  = curl_exec($ch);
$httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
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

$data       = json_decode($response, true);
$answerText = $data['content'][0]['text'] ?? 'Ich konnte keine Antwort finden.';

echo json_encode(['answer' => $answerText]);
