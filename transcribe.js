// LexiNote – Claude Edition
// Transkription via Deepgram (chunk-basiert, server-seitig), KI via Claude API.
// iOS-kompatibel, robuste Fehlerbehandlung, automatische Wiederholung, localStorage-Backup.

document.addEventListener('DOMContentLoaded', () => {

    // ── DOM-Elemente ──────────────────────────────────────────────────────────
    const startBtn          = document.getElementById('startBtn');
    const stopBtn           = document.getElementById('stopBtn');
    const transcriptPre     = document.getElementById('transcriptText');
    const transcriptContainer = document.getElementById('transcriptContainer');
    const summarizeBtn      = document.getElementById('summarizeBtn');
    const saveTranscriptBtn = document.getElementById('saveTranscriptBtn');
    const qaContainer       = document.getElementById('qaContainer');
    const qaToggle          = document.getElementById('qaToggle');
    const statusDot         = document.getElementById('statusDot');
    const statusText        = document.getElementById('statusText');

    // Model-Selectoren
    const transcriptionModelSelect = document.getElementById('transcriptionModelSelect');
    const aiModelSelect            = document.getElementById('aiModelSelect');

    // Zusammenfassungs-Modal
    const summaryModal         = document.getElementById('summaryModal');
    const summaryTextContainer = document.getElementById('summaryTextContainer');
    const copySummaryBtn       = document.getElementById('copySummaryBtn');
    const summaryCloseBtn      = summaryModal.querySelector('.close-btn');

    // Archiv-Modal
    const archiveList       = document.getElementById('archiveList');
    const archiveViewModal  = document.getElementById('archiveViewModal');
    const archiveTitle      = document.getElementById('archiveTitle');
    const archiveText       = document.getElementById('archiveText');
    const customPrompt      = document.getElementById('customPrompt');
    const reSummarizeBtn    = document.getElementById('reSummarizeBtn');
    const archiveCloseBtn   = archiveViewModal.querySelector('.close-btn');

    // Dokument-Upload
    const documentUploadInput = document.getElementById('documentUploadInput');
    const uploadedDocsContainer = document.getElementById('uploadedDocsContainer');

    // ── Zustand ───────────────────────────────────────────────────────────────
    let mediaRecorder       = null;
    let mediaStream         = null;
    let audioChunks         = [];          // Für die finale Audioaufnahme (Archiv)
    let isRecording         = false;
    let finalTranscriptSegments = [];
    let uploadedDocuments   = [];          // IDs der hochgeladenen Dokumente
    let pendingChunks       = 0;           // Anzahl laufender Chunk-Requests

    // ── Einstellungen (persistiert via localStorage) ──────────────────────────
    function getSetting(key, defaultVal) {
        return localStorage.getItem('lexinote_' + key) || defaultVal;
    }
    function setSetting(key, val) {
        localStorage.setItem('lexinote_' + key, val);
    }

    // Modelle initialisieren
    const defaultTranscriptionModel = (typeof DEFAULT_TRANSCRIPTION_MODEL !== 'undefined')
        ? DEFAULT_TRANSCRIPTION_MODEL : 'nova-3';
    const defaultAiModel = (typeof DEFAULT_AI_MODEL !== 'undefined')
        ? DEFAULT_AI_MODEL : 'claude-sonnet-4-6';

    let transcriptionModel = getSetting('transcriptionModel', defaultTranscriptionModel);
    let aiModel            = getSetting('aiModel', defaultAiModel);

    if (transcriptionModelSelect) {
        transcriptionModelSelect.value = transcriptionModel;
        transcriptionModelSelect.addEventListener('change', () => {
            transcriptionModel = transcriptionModelSelect.value;
            setSetting('transcriptionModel', transcriptionModel);
        });
    }
    if (aiModelSelect) {
        aiModelSelect.value = aiModel;
        aiModelSelect.addEventListener('change', () => {
            aiModel = aiModelSelect.value;
            setSetting('aiModel', aiModel);
        });
    }

    // ── Status-Anzeige ────────────────────────────────────────────────────────
    function setStatus(type, text) {
        if (!statusDot || !statusText) return;
        statusDot.className  = 'status-dot status-' + type;
        statusText.textContent = text;
    }

    // ── localStorage-Backup ───────────────────────────────────────────────────
    const LS_KEY = 'lexinote_live_transcript';

    function saveToLocalStorage() {
        try {
            localStorage.setItem(LS_KEY, JSON.stringify({
                segments:  finalTranscriptSegments,
                timestamp: Date.now()
            }));
        } catch (e) { /* Speicher voll – ignorieren */ }
    }

    function loadFromLocalStorage() {
        try {
            const saved = localStorage.getItem(LS_KEY);
            if (!saved) return false;
            const data = JSON.parse(saved);
            // Älter als 12 Stunden? Verwerfen.
            if (Date.now() - data.timestamp > 12 * 60 * 60 * 1000) {
                localStorage.removeItem(LS_KEY);
                return false;
            }
            if (Array.isArray(data.segments) && data.segments.length > 0) {
                finalTranscriptSegments = data.segments;
                updateTranscriptDisplay();
                setStatus('idle', 'Letztes Transkript wiederhergestellt (' + data.segments.length + ' Segmente)');
                return true;
            }
        } catch (e) {}
        return false;
    }

    // ── Transkript-Anzeige ────────────────────────────────────────────────────
    function updateTranscriptDisplay() {
        transcriptPre.innerText = finalTranscriptSegments.join(' ');
        transcriptContainer.scrollTop = transcriptContainer.scrollHeight;
    }

    // ── Audio-Chunk senden (mit exponentialem Backoff) ────────────────────────
    async function sendAudioChunk(blob, attempt = 0) {
        if (!blob || blob.size < 512) return; // Zu kleine Chunks überspringen

        pendingChunks++;
        const formData = new FormData();
        formData.append('audio', blob, 'chunk.' + (blob.type.includes('mp4') ? 'mp4' : 'webm'));
        formData.append('model', transcriptionModel);

        try {
            const response = await fetch('transcribe_chunk.php', {
                method: 'POST',
                body:   formData
            });

            if (!response.ok) {
                const errData = await response.json().catch(() => ({}));
                throw new Error('HTTP ' + response.status + (errData.error ? ': ' + errData.error : ''));
            }

            const data = await response.json();
            if (data.text && data.text.trim()) {
                finalTranscriptSegments.push(data.text.trim());
                saveToLocalStorage();
                updateTranscriptDisplay();

                // Fragen erkennen und an Claude weiterleiten
                if (data.text.includes('?') && qaToggle && qaToggle.checked) {
                    const context = finalTranscriptSegments.slice(-8).join(' ');
                    getAnswerForQuestion(data.text.trim(), context);
                }
            }
        } catch (err) {
            console.warn('Chunk-Fehler (Versuch ' + (attempt + 1) + '):', err.message);
            if (attempt < 3) {
                const delay = Math.pow(2, attempt) * 1500; // 1.5s, 3s, 6s
                await new Promise(r => setTimeout(r, delay));
                await sendAudioChunk(blob, attempt + 1);
            } else {
                console.error('Chunk nach 4 Versuchen aufgegeben – Segment verloren.');
                setStatus('error', 'Transkriptions-Fehler (Chunk verloren)');
            }
        } finally {
            pendingChunks--;
            // Wenn alle Chunks verarbeitet sind, Status aktualisieren
            if (isRecording && pendingChunks === 0) {
                setStatus('recording', 'Aufnahme läuft');
            }
        }
    }

    // ── Aufnahme starten ──────────────────────────────────────────────────────
    startBtn.onclick = async () => {
        // UI zurücksetzen
        summarizeBtn.style.display    = 'none';
        saveTranscriptBtn.style.display = 'none';
        saveTranscriptBtn.disabled    = false;
        saveTranscriptBtn.textContent = 'Transkript & Audio speichern';
        qaContainer.innerHTML         = '';
        transcriptPre.innerText       = '';
        finalTranscriptSegments       = [];
        audioChunks                   = [];
        uploadedDocuments             = [];
        if (uploadedDocsContainer) uploadedDocsContainer.innerHTML = '';
        localStorage.removeItem(LS_KEY);

        startBtn.disabled = true;
        setStatus('connecting', 'Mikrofon wird geöffnet…');

        try {
            mediaStream = await navigator.mediaDevices.getUserMedia({
                audio: {
                    channelCount:      1,
                    echoCancellation:  true,
                    noiseSuppression:  true,
                    autoGainControl:   true,
                },
                video: false
            });
        } catch (err) {
            alert('Mikrofon-Zugriff verweigert: ' + err.message);
            startBtn.disabled = false;
            setStatus('idle', 'Bereit');
            return;
        }

        // MIME-Typ bestimmen: iOS Safari → audio/mp4, alle anderen → audio/webm
        let mimeType = 'audio/webm;codecs=opus';
        if (!MediaRecorder.isTypeSupported(mimeType)) {
            mimeType = MediaRecorder.isTypeSupported('audio/webm') ? 'audio/webm' : 'audio/mp4';
        }

        try {
            mediaRecorder = new MediaRecorder(mediaStream, { mimeType });
        } catch (e) {
            // Fallback ohne expliziten MIME-Typ (Browser wählt selbst)
            mediaRecorder = new MediaRecorder(mediaStream);
        }

        // Jeder Chunk wird sofort an den Server geschickt
        mediaRecorder.ondataavailable = async (event) => {
            if (event.data && event.data.size > 0) {
                audioChunks.push(event.data); // Für Archiv-Speicherung
                setStatus('processing', 'Transkribiere…');
                await sendAudioChunk(event.data);
            }
        };

        mediaRecorder.onerror = (event) => {
            console.error('MediaRecorder-Fehler:', event.error);
            setStatus('error', 'Aufnahme-Fehler: ' + (event.error?.message || 'Unbekannt'));
        };

        mediaRecorder.onstart = () => {
            isRecording = true;
            stopBtn.disabled  = false;
            qaToggle.disabled = false;
            setStatus('recording', 'Aufnahme läuft');
        };

        mediaRecorder.onstop = () => {
            isRecording = false;
        };

        // Alle 5 Sekunden einen Chunk erzeugen und senden
        mediaRecorder.start(5000);
    };

    // ── Aufnahme stoppen ──────────────────────────────────────────────────────
    stopBtn.onclick = () => cleanup();

    function cleanup() {
        isRecording = false;

        if (mediaRecorder && mediaRecorder.state !== 'inactive') {
            mediaRecorder.stop();
        }
        if (mediaStream) {
            mediaStream.getTracks().forEach(t => t.stop());
            mediaStream = null;
        }

        startBtn.disabled = false;
        stopBtn.disabled  = true;
        qaToggle.disabled = true;

        if (finalTranscriptSegments.length > 0) {
            summarizeBtn.style.display    = 'inline-block';
            saveTranscriptBtn.style.display = 'inline-block';
            setStatus('idle', 'Aufnahme beendet – ' + finalTranscriptSegments.length + ' Segmente');
        } else {
            setStatus('idle', 'Bereit');
        }

        loadArchive();
    }

    // ── Dokument-Upload ───────────────────────────────────────────────────────
    if (documentUploadInput) {
        documentUploadInput.addEventListener('change', async () => {
            const files = Array.from(documentUploadInput.files);
            for (const file of files) {
                await uploadDocument(file);
            }
            documentUploadInput.value = ''; // Input zurücksetzen
        });
    }

    async function uploadDocument(file) {
        const formData = new FormData();
        formData.append('document', file);

        const preview = document.createElement('div');
        preview.className = 'doc-item doc-uploading';
        preview.textContent = file.name + ' (lädt…)';
        if (uploadedDocsContainer) uploadedDocsContainer.appendChild(preview);

        try {
            const response = await fetch('upload_document.php', {
                method: 'POST',
                body:   formData
            });
            const data = await response.json();
            if (!response.ok) throw new Error(data.error || 'Upload fehlgeschlagen');

            uploadedDocuments.push(data.id);
            preview.className   = 'doc-item doc-ready';
            preview.textContent = data.name + ' ✓';
            preview.dataset.docId = data.id;

            // Löschen-Button
            const removeBtn = document.createElement('button');
            removeBtn.className = 'doc-remove-btn';
            removeBtn.textContent = '✕';
            removeBtn.onclick = () => {
                uploadedDocuments = uploadedDocuments.filter(id => id !== data.id);
                preview.remove();
            };
            preview.appendChild(removeBtn);
        } catch (err) {
            preview.className   = 'doc-item doc-error';
            preview.textContent = file.name + ' – Fehler: ' + err.message;
        }
    }

    // ── Q&A-Funktionalität (via Claude) ──────────────────────────────────────
    async function getAnswerForQuestion(question, context) {
        const qaItem    = document.createElement('div');
        qaItem.className = 'qa-item';
        const questionEl = document.createElement('div');
        questionEl.className = 'question';
        questionEl.textContent = question;
        const answerEl  = document.createElement('div');
        answerEl.className = 'answer loading';
        answerEl.textContent = 'Antwort wird gesucht…';
        qaItem.appendChild(questionEl);
        qaItem.appendChild(answerEl);
        qaContainer.prepend(qaItem);

        try {
            const response = await fetch('answer_question.php', {
                method:  'POST',
                headers: { 'Content-Type': 'application/json' },
                body:    JSON.stringify({ question, context, model: aiModel })
            });
            const result = await response.json();
            if (!response.ok) throw new Error(result.error || 'Unbekannter Fehler');
            answerEl.textContent = result.answer;
            answerEl.classList.remove('loading');
        } catch (err) {
            answerEl.textContent = 'Fehler: ' + err.message;
            answerEl.style.color  = '#ff6b6b';
            answerEl.classList.remove('loading');
        }
    }

    // ── Zusammenfassung (via Claude) ──────────────────────────────────────────
    async function executeSummarization(text, prompt) {
        const btn = document.activeElement?.id === 'reSummarizeBtn' ? reSummarizeBtn : summarizeBtn;
        const origText = btn.textContent;
        btn.disabled = true;
        btn.textContent = 'Erstelle…';

        try {
            const response = await fetch('summarize.php', {
                method:  'POST',
                headers: { 'Content-Type': 'application/json' },
                body:    JSON.stringify({
                    text,
                    prompt,
                    model:     aiModel,
                    documents: uploadedDocuments
                })
            });
            if (!response.ok) {
                const err = await response.json().catch(() => ({}));
                throw new Error(err.error || 'Server-Fehler: ' + response.statusText);
            }
            const summary = await response.json();
            // Markdown-ähnliche Formatierung: **fett** und Zeilenumbrüche erhalten
            summaryTextContainer.innerHTML = formatSummary(summary.text);
            summaryModal.style.display = 'block';
        } catch (err) {
            alert('Fehler bei der Zusammenfassung: ' + err.message);
        } finally {
            btn.disabled = false;
            btn.textContent = origText;
        }
    }

    // Einfache Markdown-Formatierung für die Zusammenfassung
    function formatSummary(text) {
        return text
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
            .replace(/\n/g, '<br>');
    }

    summarizeBtn.onclick = () =>
        executeSummarization(finalTranscriptSegments.join(' '), defaultSummaryPrompt);

    reSummarizeBtn.onclick = () => {
        archiveViewModal.style.display = 'none';
        executeSummarization(archiveText.textContent, customPrompt.value);
    };

    // ── Speichern (Transkript + Audio) ────────────────────────────────────────
    saveTranscriptBtn.onclick = async () => {
        const fullText = finalTranscriptSegments.join('\n\n');
        if (fullText.length < 1) {
            alert('Kein Transkript zum Speichern vorhanden.');
            return;
        }

        saveTranscriptBtn.disabled = true;
        saveTranscriptBtn.textContent = 'Speichere…';

        // Alle Audio-Chunks zu einer Datei zusammenführen
        const audioMimeType = audioChunks.length > 0 ? audioChunks[0].type : 'audio/webm';
        const audioBlob = new Blob(audioChunks, { type: audioMimeType });

        const formData = new FormData();
        formData.append('text', fullText);
        const audioExt = audioMimeType.includes('mp4') ? 'mp4' : 'webm';
        formData.append('audio', audioBlob, 'aufnahme.' + audioExt);

        try {
            const response = await fetch('save_session.php', {
                method: 'POST',
                body:   formData
            });
            const result = await response.json();
            if (!response.ok) throw new Error(result.error || 'Unbekannter Serverfehler.');
            saveTranscriptBtn.textContent = 'Gespeichert ✓';
            localStorage.removeItem(LS_KEY);
            loadArchive();
        } catch (err) {
            alert('Fehler beim Speichern: ' + err.message);
            saveTranscriptBtn.disabled = false;
            saveTranscriptBtn.textContent = 'Transkript & Audio speichern';
        }
    };

    // ── Archiv ────────────────────────────────────────────────────────────────
    async function loadArchive() {
        try {
            const response = await fetch('archive_handler.php?action=list_files');
            const files    = await response.json();
            archiveList.innerHTML = '';
            files.forEach(file => {
                const li   = document.createElement('li');
                const date = new Date(file.date * 1000);
                li.textContent    = 'Transkript vom ' + date.toLocaleDateString('de-CH') + ' um ' + date.toLocaleTimeString('de-CH') + ' Uhr';
                li.dataset.filename = file.filename;
                li.addEventListener('click', () => openTranscript(file.filename));
                archiveList.appendChild(li);
            });
        } catch (err) {
            console.error('Archiv konnte nicht geladen werden:', err);
            archiveList.innerHTML = '<li>Fehler beim Laden des Archivs.</li>';
        }
    }

    async function openTranscript(filename) {
        try {
            const response = await fetch('archive_handler.php?action=get_content&file=' + encodeURIComponent(filename));
            const data     = await response.json();
            if (data.error) throw new Error(data.error);

            archiveTitle.textContent = 'Archiviertes Transkript: ' + filename.replace('transkript_', '').replace('.txt', '').replace(/_/g, ' ');
            archiveText.textContent  = data.content;
            customPrompt.value       = defaultSummaryPrompt;

            archiveViewModal.style.display = 'block';
        } catch (err) {
            alert('Fehler beim Öffnen des Transkripts: ' + err.message);
        }
    }

    // ── Text kopieren ─────────────────────────────────────────────────────────
    copySummaryBtn.onclick = async () => {
        try {
            await navigator.clipboard.writeText(summaryTextContainer.innerText);
            copySummaryBtn.textContent = 'Kopiert ✓';
            setTimeout(() => { copySummaryBtn.textContent = 'Text kopieren'; }, 2000);
        } catch (err) {
            alert('Konnte den Text nicht kopieren.');
        }
    };

    // ── Modal-Logik ───────────────────────────────────────────────────────────
    summaryCloseBtn.onclick  = () => { summaryModal.style.display = 'none'; };
    archiveCloseBtn.onclick  = () => { archiveViewModal.style.display = 'none'; };
    window.onclick = (event) => {
        if (event.target === summaryModal)    summaryModal.style.display = 'none';
        if (event.target === archiveViewModal) archiveViewModal.style.display = 'none';
    };

    // ── Initialisierung ───────────────────────────────────────────────────────
    setStatus('idle', 'Bereit');
    loadFromLocalStorage(); // Eventuell unterbrochene Session wiederherstellen
    loadArchive();
});
