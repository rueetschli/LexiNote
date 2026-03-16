<?php
session_start();
require_once 'config.php';
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header('Location: login.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>LexiNote</title>
    <link rel="stylesheet" href="styles.css" />
    <link rel="icon" href="data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22><text y=%22.9em%22 font-size=%2290%22>🎙️</text></svg>">
</head>
<body>

    <a href="logout.php" id="logoutBtn" class="btn">Logout</a>

    <h1>LexiNote</h1>
    <p>Starte die Aufnahme, um die Vorlesung live zu transkribieren. Dokumente und Fotos können jederzeit hinzugefügt werden und fliessen in die Zusammenfassung ein.</p>

    <!-- ── Einstellungen ─────────────────────────────────────────────────── -->
    <div class="settings-bar">
        <div class="setting-group">
            <label for="transcriptionModelSelect">Transkriptions-Modell</label>
            <select id="transcriptionModelSelect" class="model-select">
                <option value="nova-3">Deepgram Nova-3 (günstigst)</option>
                <option value="nova-2">Deepgram Nova-2 (ausgewogen)</option>
                <option value="enhanced">Deepgram Enhanced (präzise)</option>
            </select>
        </div>
        <div class="setting-group">
            <label for="aiModelSelect">KI-Modell (Zusammenfassung & Q&amp;A)</label>
            <select id="aiModelSelect" class="model-select">
                <option value="claude-haiku-4-5-20251001">Claude Haiku (schnell &amp; günstig)</option>
                <option value="claude-sonnet-4-6">Claude Sonnet (empfohlen)</option>
                <option value="claude-opus-4-6">Claude Opus (bestes Ergebnis)</option>
            </select>
        </div>
        <div class="status-indicator">
            <span id="statusDot" class="status-dot status-idle"></span>
            <span id="statusText">Bereit</span>
        </div>
    </div>

    <!-- ── Haupt-Layout ──────────────────────────────────────────────────── -->
    <div class="main-container">

        <!-- Linke Spalte: Transkript -->
        <div class="transcription-column">
            <h2>Live-Transkript</h2>

            <div class="controls">
                <button id="startBtn" class="btn btn-start">Start</button>
                <button id="stopBtn" class="btn btn-stop" disabled>Stop</button>
                <button id="summarizeBtn" class="btn btn-summarize" style="display:none;">Zusammenfassung erstellen</button>
                <button id="saveTranscriptBtn" class="btn btn-secondary" style="display:none;">Transkript &amp; Audio speichern</button>
            </div>

            <div id="transcriptContainer">
                <pre id="transcriptText"></pre>
            </div>

            <!-- Dokument-Upload -->
            <div class="document-section">
                <h3>Dokumente &amp; Fotos</h3>
                <p class="doc-hint">Lade Handouts oder Fotos der Tafel hoch – sie werden in die Zusammenfassung einbezogen.</p>
                <label for="documentUploadInput" class="btn btn-secondary btn-upload">
                    Datei hinzufügen
                </label>
                <input type="file" id="documentUploadInput"
                       accept="image/jpeg,image/png,image/gif,image/webp,application/pdf"
                       multiple style="display:none;" />
                <div id="uploadedDocsContainer" class="uploaded-docs"></div>
            </div>
        </div>

        <!-- Rechte Spalte: Q&A -->
        <div class="qa-column">
            <div class="qa-header">
                <h2>Live-Fragen &amp; Antworten</h2>
                <div class="toggle-switch">
                    <input type="checkbox" id="qaToggle" checked disabled>
                    <label for="qaToggle" class="slider"></label>
                    <span>KI aktiv</span>
                </div>
            </div>
            <div id="qaContainer"></div>
        </div>

    </div>

    <!-- ── Archiv ────────────────────────────────────────────────────────── -->
    <div id="archiveContainer">
        <h2>Archiv</h2>
        <ul id="archiveList"></ul>
    </div>

    <!-- ── Modal: Zusammenfassung ────────────────────────────────────────── -->
    <div id="summaryModal" class="modal">
        <div class="modal-content">
            <span class="close-btn">&times;</span>
            <h2>Zusammenfassung der Vorlesung</h2>
            <div id="summaryTextContainer" class="summary-content"></div>
            <button id="copySummaryBtn" class="btn" style="margin-top:1.5rem;">Text kopieren</button>
        </div>
    </div>

    <!-- ── Modal: Archiv-Eintrag ─────────────────────────────────────────── -->
    <div id="archiveViewModal" class="modal">
        <div class="modal-content">
            <span class="close-btn">&times;</span>
            <h2 id="archiveTitle"></h2>
            <div class="modal-scroll-content" id="archiveText"></div>
            <div class="summarize-section">
                <h3>Erneut zusammenfassen</h3>
                <p style="font-size:0.9rem;margin-bottom:1rem;">
                    Passe den Prompt an, um die Zusammenfassung nach deinen Wünschen zu gestalten.
                </p>
                <textarea id="customPrompt" rows="5"></textarea>
                <button id="reSummarizeBtn" class="btn">Zusammenfassung mit diesem Prompt erstellen</button>
            </div>
        </div>
    </div>

    <script>
        // Konfigurationswerte aus PHP an JavaScript übergeben
        const defaultSummaryPrompt      = <?php echo json_encode(SUMMARY_PROMPT); ?>;
        const DEFAULT_TRANSCRIPTION_MODEL = <?php echo json_encode(DEFAULT_TRANSCRIPTION_MODEL); ?>;
        const DEFAULT_AI_MODEL          = <?php echo json_encode(DEFAULT_AI_MODEL); ?>;
    </script>
    <script src="transcribe.js"></script>
</body>
</html>
